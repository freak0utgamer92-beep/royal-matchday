<?php
if (!defined('BASE_FOLDER')) {
    http_response_code(404);
    exit;
}

return <<<'ROADMAP_JSON'
{
  "message-center": {
    "title": "Nachrichtenzentrale 2.0",
    "category": "Manageralltag",
    "description": "Dreispaltiges Postfach mit Vereinswappen, Ordnern und Suche. Karten zeigen Angebote, Spielberichte, Auslosungen und offizielle Neuigkeiten. Offene Angebote und Vertragsgespräche sind über eine Aufgabenliste erreichbar. Einstieg über das Büro, den Briefumschlag und fmMail.",
    "status": "complete",
    "version": "2.1.2",
    "position": 35,
    "public": false,
    "updated": "2026-11-28",
    "priority": "high",
    "next": "",
    "tests": "MySQL 8.0 und PHP 8.2 lokal. Postfachnavigation, Suche, Markierungen, Archiv, Papierkorb, Wiederherstellung, fremde Nachrichten-ID und CSRF-Schutz geprüft. Manager-Versand, neue Nachricht mit vorhandenem Antwortentwurf, serverseitige Entwurfswiederherstellung und Versionskonflikte, Meldungen mit Duplikatschutz und Blockieren geprüft. Zielgruppen, automatische offizielle News, optionale Glocke, Anheften, Lesebestätigung, wiederholte Zustellung und alle 15 Teststudio-Vorschauen geprüft. Version 2.1.1 lokal im Browser mit drei Vorschaufiltern ohne Lesestatusänderung, gespeichertem Kategorienzustand, Royal-Matchday-Titel, fünf Fachkarten auf Desktop und Smartphone sowie Vorher-Nachher-Werten in fmMail geprüft. Exakte Finanzbuchung mit Budgetständen, medizinischer Bericht aus Kaderdaten und Stadionangebotsablehnung mit Schutz vor Wiederholung geprüft.",
    "history": [
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": null,
            "to": "integrated"
          },
          "umfang": {
            "from": "Vereinskommunikation",
            "to": "Stadium-Experience-Postfach, Ordner, Konversationen, Modulnachrichten und Zustellübersicht"
          }
        }
      },
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "2.0.0",
            "to": "2.1.0"
          },
          "umfang": {
            "from": "Ordner, Konversationen, Modulnachrichten und Zustellübersicht",
            "to": "Live-Aufgabenfilter für Angebote und Vertragsgespräche, serverseitige Entwürfe, interne Verknüpfungen, Melden und Blockieren, Fachberichte, zielgerichtete News und Rundnachrichten sowie Aufbewahrung"
          }
        }
      },
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.0", "to": "2.1.1"},
          "umfang": {"from": "Fachberichte im dreispaltigen Postfach", "to": "Headerfilter, gruppierte Kategorien und Fachkarten für Medizin, Spielerereignisse, Finanzbuchungen, Vereinsgelände und Stadion-Sponsoring mit historischen Daten und aktuellem Angebotsstatus"}
        }
      },
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.1", "to": "2.1.2"},
          "Altbestand": {"from": "Bestehende Karten erwarten gespeicherte Datenblöcke", "to": "Altformate für Sponsoring, Bau, Medizin und Finanzen beim Lesen anhand vorhandener Daten aufbereiten"},
          "Layout": {"from": "Kategorien und Leseansicht in getrennten Scrollbereichen", "to": "Dynamisch wachsende Kategorien und Leseansicht mit Seitenscrollen. Desktop-Nachrichtenliste separat scrollbar"},
          "Prüfung": {"from": "Neue Karten lokal geprüft", "to": "Textansicht im angemeldeten STRATO-Postfach bestätigt. Altformate und neue Nachricht aus dem Stadion-Sponsoring lokal im regulären Postfach geprüft, einschließlich Bildladevorgang, Fachlink und Seitenscrollen bei 1.440, 1.024 und 390 Pixeln. STRATO-Nachprüfung steht aus."}
        }
      },
      {
        "at": "2026-11-28",
        "actor": "Projektabnahme",
        "changes": {
          "status": {"from": "integrated", "to": "complete"},
          "Abnahme": {"from": "Offen", "to": "Vom Auftraggeber als abgeschlossen und funktionsfähig bestätigt"}
        }
      }
    ]
  },
  "fmtv": {
    "title": "fmTV – Live-Pokalauslosungen",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Erlebe nationale und internationale Pokalauslosungen live im fmPad. fmTV zeigt die Ziehung mit Moderation, Vereinswappen und Paarungen in 13 Wettbewerbsstudios. Verfügbare Sendungen lassen sich im TV-Vollbild und im Re-Live ansehen.",
    "status": "integrated",
    "version": "2.1.7",
    "position": 30,
    "public": true,
    "updated": "2026-12-22",
    "priority": "high",
    "next": "Produktivfreigabe auf STRATO, Lasttest mit vielen Zuschauern, End-to-End-Mehrsaisontest der Pokalrunden, gesonderte internationale Qualifikationsrunden und weitere Pokalgeneratoren. Rangbasis der Lostöpfe anhand der konfigurierten Teilnehmerquelle je Wettbewerb prüfen. Handbewegungen und lippensynchrone Moderation für die durchgängige Studioansicht ausbauen. Darstellung, hochgeladene Wettbewerbslogos und die gepufferte Live-Animation der 13 integrierten Studios auf STRATO prüfen. Verwaltung eigener Medien und Re-Live-Aufbewahrung ausbauen.",
    "tests": "0.4.21: STRATO meldete 2,16 GB, 74 abgeschlossene Runtime-Zustände mit 299,5 MiB Nutzdaten wurden auf dem Server entfernt und ALTER TABLE FORCE erfolgreich ausgeführt. Lokale MariaDB: vier Stunden Trace-Aufbewahrung, Reserve-Ausschluss, Schutz offener und noch präsentierter Spiele, Archivierung ohne vorhandenen Checkpoint bestätigt. Die Runtime-Tabelle sank auf 38,5 MiB. Automatische transparente MariaDB-Kompression der Live-Ereignisse, Matchberichte und Runtime-Payloads sowie bedarfsgerechte Verdichtung ergänzt und lokal verifiziert. Die STRATO-Schreibfreigabe bleibt zu prüfen. 0.4.20: Nationale Pokale ohne aktive teilnahmeberechtigte Liga aufgrund der Länderkonfiguration für Veröffentlichungen ausgeschlossen. 0.4.19: Hintergrund-Auslosungen erzeugen keine öffentlichen News. Gemischte Wettbewerbe bleiben sichtbar. Migration auf MySQL 8 mit PHP 8.2 wiederholt. Je acht internationale Spielpläne mit vier und sechs Lostöpfen auf Spieltage, Heim- und Auswärtsbilanz, Ländergrenzen und Dubletten geprüft. Zwei Zuschauer, keine vorzeitigen Paarungen, einmalige Veröffentlichung und News, privater Adminzugriff und Spielwelttrennung geprüft. Studio-Layout im Edge bei 1.440, 1.280, 768, 390 und 320 Pixeln mit internationalen K.-o.-Runden (8), nationalen Pokalen (16 und 128), vollständiger Ligaphase (36), öffentlicher Testsendung, privatem Teststudio und Re-Live geprüft. Innere Scrollbereiche, Vollbildwechsel, Heim-/Auswärtszuordnung, Fortschritt und abgeschnittene Auswahlwerte geprüft. AdminCenter-Freigabe und regulärer Managerzugriff lokal geprüft. fmTV 2.0 lokal mit MySQL-8-Migration, unveränderlichen Medienprofilen, 128er-Testauslosung und Regelregression geprüft. Browserprüfung für WebM, GIF, Grafikfallback, Sequenztest, Unterbrechung und Wiederaufnahme sowie die Studioansicht von 320 bis 1.440 Pixeln. AdminCenter und Bandbreitenrechner mit dem 45-MB-, 7,5-GB- und 100-Mbit/s-Beispiel geprüft. Version 2.0.1 mit Teaser, einzelner Vereinsenthüllung, sofortiger Teilpaarung, Zurückspulen, Vorschau der vier Studiomotive und echten Vereinen im Testbetrieb geprüft. Version 2.0.2 im Browser beim Öffnen, Enthüllen und Zurückspulen für Heim- und Auswärtsteam geprüft. Version 2.1 mit 13 Studiozuordnungen und gespeicherten Medienprofilen auf MySQL 8 geprüft. Bühne, Zettel, Live-Test, Re-Live und mobile Darstellung in Edge geprüft. Version 2.1.1 mit durchgängiger Bühne beim Ziehen und Öffnen, Logo aus der Wettbewerbskonfiguration, Bauchbinde bei Teilpaarung und bestätigter Paarung sowie sichtbarem Zettel vor dem Moderationsaufruf geprüft. 13 Kugelfarben geprüft, Edge-Abnahme bei 320 bis 1.440 Pixeln einschließlich TV-Vollbild und Ligaphase. Version 2.1.2 mit identischer Papiertextur und Geometrie vor und nach der Drehung, Zwischenbild und Rücksprung, synchroner Moderation, Treffer für Pokalnamen mit Saison oder Studiotest-Zusatz, Upload-Priorität und lokalem Logo-Ersatzpfad geprüft. Wettbewerbsfarben mit Quellen im Studiokatalog dokumentiert. Version 2.1.3 mit 13 eindeutigen Sendelogos, individuellen Positionen, gleicher Zettelrückseite und fließender Vergrößerung der Vorderseite im Studio geprüft. Version 2.1.4 mit tiefer und größer platzierten Logos und geprüftem Abstand zu Kugel und Zettel. Version 2.1.5 wartet vor dem Sendungsstart auf die Studiokulisse und nutzt bei Ladeproblemen ein Ersatzbild. Version 2.1.6 ordnet beide Kugelreihen mittig innerhalb des Lostopfs an. Logo und Moderator behalten die gespeicherte Position und das Logo seine Größe in allen Ziehungsphasen. Version 2.1.7 lokal in Edge mit sofortiger Tonprobe, getrenntem Stummschalten, Tonausgabe beim Ziehen, fehlender lokaler Stimme und fehlender WebAudio-Unterstützung geprüft. STRATO-Abnahme ausstehend.",
    "history": [
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": null,
            "to": "integrated"
          },
          "version": {
            "from": "",
            "to": "1.0"
          }
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "1.0",
            "to": "1.1"
          },
          "umfang": {
            "from": "Vertikal gestapeltes Auslosungsstudio und Testformular",
            "to": "Fest eingepasstes Studio mit drei Bereichen, mobilen Listen, TV-Vollbild, neuer Ziehungsszene und lesbaren Teststudio-Auswahlfeldern"
          }
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "1.1", "to": "2.0"},
          "umfang": {"from": "Grafische Ziehung im fmPad", "to": "Lokale WebM-Sequenzen, GIF- und Grafikfallback, Studioprofile mit gespeicherter Version, Sprachmoderation und erweiterte Testsendungen"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.0", "to": "2.0.1"},
          "umfang": {"from": "Paarungsanzeige nach Bestätigung und farblich getöntes Universalstudio", "to": "Teaser, sofortige Teilpaarungen und Hervorhebung im Lostopf, vier Studiomotive und vorhandene Wettbewerbsgrafiken im Teststudio"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.0.1", "to": "2.0.2"},
          "umfang": {"from": "Text auf dem Zettel beim Öffnen", "to": "Leere Zettelrückseite beim Öffnen, Vereinsname und Wappen auf der Vorderseite bei der Enthüllung"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.0.2", "to": "2.1"},
          "umfang": {"from": "Vier einfache Studiomotive", "to": "13 zugeordnete Wettbewerbskulissen mit zusammengesetzter Auslosungsbühne und gespeicherter Medienzuordnung"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1", "to": "2.1.1"},
          "umfang": {"from": "Videoausschnitt bei der Ziehung und separate Paarungsanzeige", "to": "Durchgehende Studiobühne mit Wettbewerbslogo, farbigen Kugeln, synchroner Enthüllung und Paarung in der Bauchbinde"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.1", "to": "2.1.2"},
          "umfang": {"from": "Getrennte Zettelgrafiken und Farbtonfilter", "to": "Ein Zettel mit durchgehender Drehung, Logoauflösung aus Uploads und Projektdateien, Wettbewerbsfarben aus Veranstalterreferenzen"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.2", "to": "2.1.3"},
          "umfang": {"from": "Einheitliche Logoposition und Zettelgröße", "to": "13 geprüfte Wettbewerbslogos mit eigenen Studiopositionen und Zoom bei der Vereinsenthüllung"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.3", "to": "2.1.4"},
          "umfang": {"from": "Kompakte Wettbewerbslogos im oberen Studiobereich", "to": "Größere Wettbewerbslogos weiter in der Mitte mit Platz für Kugel und Zettel bei der Ziehung"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.4", "to": "2.1.5"},
          "umfang": {"from": "Studiokulisse lädt während des Sendungsstarts", "to": "Vorgeladene Kulisse und individuell gespeicherte Logo-Platzierung aus dem AdminCenter"}
        }
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {"public": {"from": false, "to": true}, "version": {"from": "2.1.5", "to": "2.1.6"}, "umfang": {"from": "Versetzte Kugelreihen", "to": "Zentrierte Kugelreihen im Lostopf"}}
      },
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "version": {"from": "2.1.6", "to": "2.1.7"},
          "umfang": {"from": "Tonschalter warten auf das nächste passende Ereignis", "to": "Sofortige Tonprobe, sichtbarer Schalterzustand, unabhängiges Stummschalten und Hinweis bei fehlender Audio-Unterstützung"}
        }
      }
    ]
  },
  "fmtv-logo-editor": {
    "title": "fmTV – Studio-Editor für Auslosungen",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Studio-Vorschau im AdminCenter für 13 Wettbewerbe. Logo und Moderator per Maus, Touch, Tastatur oder Zahlenfeldern verschieben. Das Logo lässt sich zusätzlich skalieren. Die gespeicherte Platzierung gilt beim nächsten Öffnen der Sendung. Die Studiovorgabe kann wiederhergestellt werden.",
    "status": "integrated",
    "version": "2.1.6",
    "position": 31,
    "public": false,
    "updated": "2026-11-27",
    "priority": "normal",
    "next": "Logo-Platzierung und Start der Copa-del-Rey-Studiokulisse auf STRATO abnehmen.",
    "tests": "Lokal im AdminCenter und Edge mit Verschieben, Skalieren, Speichern, Neuladen, Tastatur, mobiler Vorschau und Wiederherstellen geprüft. Übernahme in reguläre Sendungen und das Teststudio mit MySQL geprüft. Die Copa-Kulisse wurde bei verzögerter und unterbrochener Bildanforderung geprüft. Version 2.1.6 ergänzt das Verschieben des Moderators und die gemeinsame Speicherung mit der Logo-Platzierung.",
    "history": [
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {"status": {"from": null, "to": "integrated"}, "version": {"from": "", "to": "2.1.5"}}
      },
      {
        "at": "2026-11-27",
        "actor": "Projektstand",
        "changes": {"version": {"from": "2.1.5", "to": "2.1.6"}, "umfang": {"from": "Logo-Platzierung", "to": "Logo- und Moderatorplatzierung pro Wettbewerb"}}
      }
    ]
  },
  "fmtv-formate": {
    "release": "draft",
    "public_title": "The Golden Night",
    "public_summary": "Die internationale Preisverleihung und historische Galas werden auf fmTV präsentiert.",
    "title": "fmTV – Weitere Sendungsformate",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Liga-Galas, internationale Final-Awards und die globale Golden Night nutzen das fmTV-Programm und zeitgesteuerte Enthüllungen. Das private Award-Teststudio spielt beide Galas im AdminCenter und im fmPad mit bewegter Bühnenbeleuchtung, 29 kategoriespezifischen Trophäen, vollständiger Programmleiste und zeitgesteuerten Überblendungen bis zur Siegerenthüllung ab. Die Liga-Gala lädt Liganame, Logo und Meistertrophäe aus dem vorhandenen Bestand. Der Meistertitel kommt aus der Tabelle. Für Jury- und Community-Wahlen gibt es Nominierungsszenen, für die Saisonelf ein Spielfeld.",
    "status": "integrated",
    "version": "1.6.1 (Handyansicht)",
    "position": 31,
    "public": false,
    "updated": "2026-12-04",
    "priority": "normal",
    "next": "Preisverleihungen, Admin-Teststudio im angemeldeten fmPad und Ausfallverhalten auf STRATO abnehmen. Live-Konferenz und Deadline Day befinden sich weiterhin in Planung.",
    "tests": "MySQL 8.0.46 prüft beide Testgalas mit fiktiven, aktuellen und veröffentlichten Daten, den Einzelaward, Admin-Zugriff und unveränderte Produktivtabellen. Edge bei 390 und 1.440 Pixeln prüft den Gala-Player im AdminCenter mit Szenensprung, Szenenwiederholung, Pause und 10-facher Geschwindigkeit. Die Conference-League-Umschaltung wurde mit offenen und abgeschlossenen Finals geprüft. Version 1.3.1 wurde im echten lokalen fmPad-Layout bei 390 und 1.440 Pixeln mit animierten Intros, DB-Spieler- und Vereinsenthüllung sowie Rückkehr zur gespeicherten Testauswahl geprüft. Version 1.3.2 prüft den direkten Start beider Galas mit dem lokalen MySQL-Teilnehmerbestand sowie die optionale manuelle Auswahl. Version 1.4 in Edge bei 390 und 1.440 Pixeln mit Wechsel der Trophäe, geblätterten Nominierungen, Punkten, Jurywertung und zeitversetztem Siegerbild geprüft. Version 1.5 in Edge bei 390 und 1.440 Pixeln mit vollständigem Programm, bewegter Beleuchtung, Pause, Szenensprung, Finalisten-Überblendung und durchgehend sichtbarer Trophäe geprüft. Alle 29 Trophäen wurden neu freigestellt. Version 1.6 prüft Ligaauswahl, Vorhandensein der Liga-Assets, an den Vergabemodus gebundene Szenen und die Saisonelf im Teststudio. Version 1.6.1: Golden Night lokal in Edge bei 320, 390 und 430 Pixeln im Hochformat, bei 844 × 390 und 1.440 × 900 geprüft. 16:9-Bühne, kompakte Bedienung im simulierten mobilen Vollbild, Bewertungskriterien und synchrones Blättern der Nominierungen und Rangliste geprüft. iPhone-Safari und STRATO stehen zur Abnahme aus.",
    "history": [{"at":"2026-12-02","actor":"Projektstand","changes":{"umfang":{"from":"Planung zusätzlicher fmTV-Formate","to":"Golden Night für Saison-Awards mit zeitgesteuerter Enthüllung und Wiederholung"}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"umfang":{"from":"fmTV-Enthüllung pro Liga","to":"Eigene globale, nationale und internationale Gala-Sendungen mit Szenen und freigegebenen Ergebnisdetails."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"umfang":{"from":"Vorhandene fmTV-Studiomedien und dynamische Szenen","to":"Acht lokal gerenderte Gala-Sequenzen, animierte Enthüllung, Einzelclip-Wiederholung und separate Medienvorschau im AdminCenter."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.2","to":"1.3"},"umfang":{"from":"Medienvorschau","to":"Privater Ablauf beider Award-Galas mit drei Datenquellen, direkter Szenenwahl und vier Geschwindigkeiten."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.3","to":"1.3.1"},"umfang":{"from":"Eingebetteter Testplayer im fmPad-Formular","to":"Eigene Wiedergabeansicht mit Gala-Intros, Programm und Teilnehmern aus der Datenbank."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.3.1","to":"1.3.2"},"umfang":{"from":"Manuelle Spielwelt-Auswahl","to":"Direktstart mit automatisch ausgewählten Spielern und Vereinen sowie optionaler manueller Auswahl."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"1.3.2","to":"1.4"},"umfang":{"from":"Allgemeines Bühnenmotiv und scrollbare Listen","to":"Eigenes Bühnenbild, 29 Trophäen, Seitenwechsel und animierte Siegerenthüllung."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"1.4","to":"1.5"},"umfang":{"from":"Einzelne Bühnenbilder und geblättertes Programm","to":"Pausierbare Licht- und Kameraführung auf gemeinsamer Bühne, Finalisten-Überblendung und vollständige Programmleiste."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"1.5","to":"1.6"},"umfang":{"from":"Allgemeines Liga-Testprogramm","to":"Ligabezogene Gala mit Bestandsmedien, Meisterehrung nach Tabelle und Spielfeld für die Saisonelf."}}},
      {"at":"2026-12-04","actor":"Projektstand","changes":{"version":{"from":"1.6 (Liga-Awards)","to":"1.6.1 (Handyansicht)"}}}
    ]
  },
  "spielwelt": {
    "title": "Ligen, Wettbewerbe und Saisons",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Nationale Ligen, internationale Wettbewerbe, Spielpläne, Tabellen und Saisonverwaltung bilden die Spielwelt.",
    "status": "integrated",
    "version": "",
    "position": 10,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Konfiguration, Terminansichten, Saisonvorlagen und Automatisierungsmodi des Season Centers ausbauen. Saison 1 ohne internationale Wettbewerbe, Qualifikation, Saison 2 und mehrjährige Abschlüsse einschließlich Wiederaufnahme und Finanzbuchungen auf einer vollständigen Testspielwelt prüfen.",
    "tests": "Wettbewerbs- und Ligamodule sowie die öffentliche Spielwelt sind im Archiv vorhanden. Die neue Saisonübersicht und Award-Terminliste sind integriert. Die fachliche Mehrsaison-Abnahme steht aus.",
    "history": [
      {"at":"2026-12-02","actor":"Projektstand","changes":{"saisonplanung":{"from":"Vorhandener Season Scheduler und separate Saisonzyklen","to":"Saisonübersicht und Award-Termine im bestehenden Scheduler. Die Generierung und der Saisonabschluss laufen über die vorhandenen Funktionen."}}}
    ]
  },
  "rmd-test-season-center": {
    "title": "RMD Test Season Center – Automatisierte Mehrsaison- und Langzeitprüfung",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Echtzeit-Generalprobe mit regulärem Jobplan, bestehenden Anstoßzeiten, vollständiger Live-Präsentation und automatischem Saisonwechsel. Spieltags- und Rundenabstände werden als Kalendertage konfiguriert. Eingetragene Altstände sind für die Diagnose verfügbar. Der öffentliche Zugriff und die normalen Managerzugänge stehen auch während des Echtzeit-Probebetriebs zur Verfügung. Saisonwartungsfenster bleiben wirksam.",
    "status": "testing",
    "version": "0.4.22",
    "position": 11,
    "public": false,
    "updated": "2026-12-22",
    "priority": "high",
    "issues": "Auf STRATO verweigerte der Datenbankbenutzer INSERT auf rmd_evolution_activity. Die neue Registrierung verwendet verbindungsgebundene Sperren. Vorzeitig gespeicherte Ergebnisse und bestehende Auslosungstermine müssen anhand des Altstands überprüft werden. Externe Testzustellung benötigt getrennte Ziele.",
    "next": "STRATO-Update und Prüfung eines kompletten Echtzeit-Spieltags mit Liveticker, Tabellen, Prämien und Medien. Bestehende Auslosungen und Altbuchungen einzeln prüfen. Schiedsrichterzuordnung in Jugendwettbewerben und automatische Winter-, Saisonend- und Wiedereröffnungsprozesse am realen Termin abnehmen.",
    "tests": "0.4.22: Gastzugriff und Login auf nicht freigegebener lokaler Echtzeit-Installation geprüft, einschließlich Saisonwartung, Wiederöffnung, pausiertem und abgeschlossenem Lauf. 0.4.20: Forum-Themenaufruf trotz verweigertem INSERT auf forum_thread_read lokal geprüft. Nationale Hintergrundpokal-Foren anhand der Ligakonfiguration ausgeblendet und mit gleicher ID reaktiviert. STRATO-Referenzen 83D5D7D2 und 8DADDC0F stehen noch zur Diagnose aus. 0.4.19: MariaDB 11.8.10: Chat, Forum, fmPad, FMscore, Dashboard, Jugendtrainer-Delegation und Profiaufstellung über HTTP erfolgreich. Historische Meldung eines Hintergrundpokals ausgeblendet, gemischter Pokal sichtbar. Gastzugriff und Pausierung geprüft. STRATO-Schreibfehler benötigen aktuelle Referenzen und Datenbankdiagnose. 0.4.18: HTTP-Prüfung der Gast- und Adminzugriffe mit aufgeschobener Vorschau-Session. Die Saisonplanung sucht nach der ersten Zwei-Tage-Verlegung jeden Folgetag und vermeidet dadurch den zuvor nachgestellten wochenlangen Sprung. 30 Auslosungstermine mit ausreichendem Vorlauf und freien Sendetagen erneut geprüft. Messung auf STRATO ergab schwankende Wartezeiten vor der ersten Antwort. Die Wirkung der Änderung auf STRATO steht aus. 0.4.17: MariaDB 11.8.10 und HTTP mit verweigertem INSERT auf der bisherigen Aktivitätstabelle geprüft. Normale Ansicht auf freigegebener Testinstallation, aktive Wartung, Admin-Erreichbarkeit, Wiederöffnung und Admin-Zugriff auf der nicht freigegebenen Installation geprüft. Kalenderprüfung mit 30 nationalen und internationalen Auslosungsterminen, jeweils am eigenen Tag und mit mindestens 24 Stunden Vorlauf. Der reguläre Cron startete eine Partie des 1. Spieltags zum echten Termin. Direktaufruf vor Anstoß abgewiesen, Schiedsrichter vorher zugeordnet, vorzeitig gespeichertes Ergebnis in den geprüften Ansichten verdeckt und Datenbestand erhalten. Die Spielübersicht verwendet den echten Kalendertag. Bestehende STRATO-Daten sind noch abzunehmen. Frühere Schnelllaufprüfungen sind historische Einträge. 0.4.16: Migration und bestätigte Übernahme eines bestehenden Tests in die reale Uhrzeit auf isolierter MariaDB und über HTTP geprüft. Der gespeicherte virtuelle Prüfpunkt blieb erhalten. Regulärer Scheduler auf MariaDB 11.8.10 geprüft: abgelaufenen offenen Termin bei Übernahme erkannt, Spieltag und bestehendes Ergebnis erhalten, Partie erst zum realen Anstoß gestartet. Reguläre Frontend-Ansicht und Gästesicherung wurden mit einem Admin-Zugang geprüft. Der beschleunigte STRATO-Lauf wurde bei 50 abgeschlossenen Begegnungen pausiert. Die Umschaltung auf STRATO und der erste dort live verfolgte Spieltag stehen aus. 0.4.15: Zentralen Cron-Schlüssel im Job-Center während der Wartung per bestätigtem Admin-POST ersetzen. Isolierter MariaDB-HTTP-Test bestätigt CSRF-Schutz, Bestätigung, Ablehnung der alten URL, Authentifizierung der neuen URL und Erhalt des laufenden Tests. Der STRATO-Status meldete Fortschritt von 03:16 auf 04:00 Uhr Spielweltzeit. Der übermittelte Schlüssel wurde laut Nutzerbeleg vom externen Endpunkt abgewiesen. Zuordnung der automatischen STRATO-Aufrufe steht aus. 0.4.14: Zentraler Scheduler verarbeitete in isolierter MariaDB 11.8.10 eine reale Profipartie nach einem Sprung von 60 virtuellen Leerlaufminuten in 14,81 bis 15,71 Sekunden über zwei begrenzte Aufrufe. Mehrere Abschnitte je Aufruf, erhaltene Spielweltzeit bei Restarbeit, Zuordnung der Jobhistorie, unveränderte reguläre Sim-Fälligkeit, echte Jugendpartie und erneute HTTP-Prüfung des Adminzugangs bestätigt. Einige bisher freigegebene Fachjobs behalten ihre regulären Prüfintervalle. STRATO-Fortsetzung und vollständige Saisonläufe mit Ein- und Drei-Tages-Rhythmus sowie fünf Saisons stehen aus. 0.4.13: STRATO-Befund beim unterbrochenen Alt-Lauf: 2.364 aktive, 3.794 Hintergrund- und 6.734 Jugendspiele vorbereitet, keine abgeschlossenen Spiele. Der Job sim meldete eine inkompatible Match-Strategie bei aktiver Taktikzentrale 2.0. Testintern wird die räumliche Match-Engine mit gesicherter Rückgabe der Konfiguration verwendet; Jobhistorie, Managerlos-Zuordnung und transaktionale Speicherung korrigiert. Isolierte MariaDB: Wiederaufnahme teilweise vorbereiteter Alt-Läufe ohne doppelte Spiele, neu gestarteter Lauf mit 1.520 Profi- und 1.520 Jugendspielen, virtuelle Job-Ausführung, tatsächliche vollständige Profi- und Jugendpartie sowie erfolgreiche und fehlgeschlagene Jobhistorie geprüft. STRATO-Deployment und vollständiger Fünf-Saisons-Lauf stehen aus. P0-Zugriffssperre aus öffentlichem Gate entfernt; Verwaltungsnavigation, Jobverwaltung, Cache-POST, Systemdiagnose, unberechtigter Zugriff und gesperrte konfliktträchtige Operationen im MariaDB-HTTP-Test geprüft. Vorbereitung der Ausgangssaison erzeugt Liga-Spielpläne vor Pokal- und Jugendspielplänen; Kalenderzeit bleibt bis zur Aktivierung unverändert. Mehrere atomare Ligabatches je Cron-Aufruf, kompakte Fixture-Inserts, Vorbereitungsschritte mit Zeitbudget sowie Diagnose und sichere Wiederaufnahme über Dispatch-Sperre. Vollständiger integrierter Fünf-Saisons-Lauf bleibt offen. 0.4.12: MariaDB 11.8.10 und HTTP-Prüfung mit erreichbarer Leitstelle während des Tests, Fortschritt 0/40/100 Prozent, geschätztem Abschluss bei ausreichenden Laufzeitdaten und pausiertem Zustand. Die freigegebenen Verwaltungsansichten bleiben verfügbar. 0.4.11 auf MariaDB 11.8.10 und Edge geprüft. STRATO-AdminCenter zeigte eine Blockade durch offen vorgemerkte Generatoraufträge. Die bestätigte Teilnehmerbereinigung beendet solche Aufträge unter der gemeinsamen Generatorsperre und erhält bereits gespeicherte Vereins- und Kaderdaten. Reproduktion mit offenem Altauftrag und sechs überzähligen Vereinen, bestätigtem HTTP-Aufruf, erneuter Vorprüfung sowie CSRF geprüft. STRATO-Ausführung steht aus. 0.4.10 auf MariaDB 11.8.10 und Edge geprüft. Ausdrücklich bestätigte Bereinigung von sechs importierten, nicht zugeordneten Testvereinen ohne Generator-Herkunft in Championship und Segunda División. Automatische Migration ohne Testfreigabe bleibt wirkungslos. Vier Profi- und vier Jugendstaffeln mit je 20 Teams und 38 Spieltagen, Wiederholung, Kadererhalt, Managerbindung und CSRF geprüft. 0.4.9 auf isolierter MariaDB 11.8.10. Gemeinsame Kalender mit einem und drei Tagen Ligaabstand, Pokalrunden bis zum Halbfinale im Ligabetrieb, Finals danach, Zwei-Tage-Verlegung, Vorprüfung und gespeicherte Anstoßzeiten, 38 Spieltage in den englischen und spanischen U19-Ligen sowie nationale und internationale Slots ab der berechtigten Saison geprüft. Der Testlauf hat 1.520 Profi- und 1.520 Jugendspiele mit denselben Slots vorbereitet. 144 Champions-League-Spiele wurden über fmTV einmalig mit den geplanten Terminen veröffentlicht und 108 Youth-League-Spiele ohne fmTV angelegt. Eine vollständige Simulation bis zum Abschluss und die automatische Umplanung bereits gestarteter Spielwelten stehen aus. 0.4.8 auf isolierter MariaDB 11.8.10 geprüft. Migration verkleinert die Championship von 24 auf 20 und die Segunda División von 22 auf 20. Vier Profiligen und die vier zugehörigen U19-Staffeln mit je 38 Spieltagen und 380 Ligaspielen in der Termin-Vorschau. 18 Mannschaften ergeben 34 Spieltage. Erhalt der Vereins- und Spielerdatensätze, Schutz einer Managerbindung, Datenbankfreigabe und wiederholbare Bereinigung geprüft. Edge bestätigt CSRF-Schutz und Aktualisierung derselben archivierten Vorprüfung. Die STRATO- und Mehrsaison-Abnahmen stehen aus. 0.4.7 lokal auf MariaDB 11.8.10 und Edge geprüft. Vorschau für Pokalrunden und fmTV, internationale Auslosung ab Saison 2 und Blockade überbelegter Ligen. Die Abnahme des vollständigen STRATO-Laufs steht aus. 0.4.6 lokal auf MariaDB 11.8.10 und in Edge geprüft. Vorprüfung erneut ausführen, PlayerEvolution bestätigen und aktivieren, ungenutzten Bericht löschen und verwendeten Bericht schützen. Je 36 Schweizer und türkische Jugendmannschaften auch bei später startender zweiter Profiliga berücksichtigen und Vormerkungen erhalten. Eine offizielle fmTV-Auslosung mit Spielweltzeit bis zur einmaligen Veröffentlichung durch den regulären Dienst geprüft. STRATO und vollständige Fünf-Saisons-Abnahme offen. Rating 3.3: Testwelt-Schnelllauf auf MariaDB 11.8.10 mit 410 Vereinen, 10.660 Profis und 9.840 Jugendspielern erfolgreich. Langzeitsimulationen und STRATO-Abnahme offen. 0.4.4 lokal auf MariaDB 11.8.10: ohne Datenbankfreigabe lokale Statusnavigation ohne externe Weiterleitung geprüft. In Edge bei freigegebener Testdatenbank Schnelllauf, Wiederholung und Kaderergänzung geprüft. STRATO-Freigabe offen. 0.4.2 lokal mit MariaDB 11.8.10: Testwelt-Schnelllauf über den geschützten Admin-Endpunkt, Ablehnung einer falschen Datenbankkennung sowie Wiederaufnahme eines angehaltenen Altauftrags geprüft. Auf STRATO ist der Lauf noch abzunehmen. 0.4.1 lokal auf MySQL 8.0.44 mit Vorprüfung, transaktionaler Vorbereitung, gespeichert abweichender Jugendspielzeit, nationalen Wettbewerben und publiziertem Kalender geprüft. Fünf aufeinanderfolgende Ligaspielpläne mit zentralen und individuellen Zeiten durch den echten Generator geprüft. Vollständige Fünf-Saisons-Simulation mit allen internationalen Mannschaften und STRATO-Abnahme offen. 0.3.1 auf MariaDB 11.8.10 und MySQL 8.0.44 geprüft. Fehlende Datei 005 nachgestellt, Migrationen 005 bis 007 angewendet, Freigabe auf derselben Seite in Edge, CSRF, Demo- und Host-Sperre, erneuten Aufruf und Übernahme in einem separaten Scheduler-Prozess geprüft. Isoliertes MySQL 8.0.44 bestätigte die gemeinsame Dispatchsperre, Systemmail- und WoltLab-Sperre und Testdatenbank-Grenze. Der reguläre Saisonwechsel erzeugte zwölf Folgespiele für vier Vereine unter Spielweltzeit. Ein Award wurde zur virtuellen fmTV-Zeit veröffentlicht, ein späterer Award blieb ausstehend. Hintergrund-Routing wurde mit instrumentiertem Match-Einstieg geprüft. Für 0.2.0 wurden mit echten Scheduler-Sperren und instrumentierten Ersatzjobs die persistente Spielweltzeit, technische Protokollzeit, Pause, Fortsetzung, Wiederholung nach Prüfung, das Verbot paralleler Einzeljobs und zwei als abgeschlossen bereitgestellte Saisonübergänge geprüft. Edge zeigte den gespeicherten Stand des Probelaufs. Vollständige Spielweltsaisons stehen aus. Lokale Wettbewerbs- und Tabellenprüfung auf MySQL 8.0.44. Mehrsaisonabnahme bleibt offen. MySQL 8.0.44: neue Testlauf-Vorprüfung ohne Saisonanlage, Laufzeitmigration, gespeicherte Ligabatches, Pause und Wiederaufnahme, nationaler Pokal und 306 U19-Spiele aus den regulären Diensten. Folgeplanung für Jugend und Reserve mit vorbereiteten Ergebnissen, gespeicherter Kalender und Endzustand ohne Folgesaison mit nachgebildetem Abschluss. Edge prüft vorhandene isolierte Testfreigabe, CSRF, Demo- und Host-Sperre.",
    "history": [
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.21","to":"0.4.22"},"zugriff":{"to":"Öffentlicher Zugang während Echtzeit-Probebetrieb einschließlich Login und Gastansicht"}}},
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.20","to":"0.4.21"},"umfang":{"to":"Vierstündige Trace-Aufbewahrung, keine Jugend- und Reservetraces, regelmäßige Bereinigung abgeschlossener Laufzeitstände, transparente Payload-Kompression und bedarfsgerechte Tabellenverdichtung"}}},
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.19","to":"0.4.20"},"umfang":{"to":"Nationale Hintergrundpokale in Forum und News, Forum-Lesestatus bei Schreibsperre, Datenbankdiagnose"}}},
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.18","to":"0.4.19"},"umfang":{"to":"Manager-Schnittstellen im geschützten Echtzeit-Betabetrieb, Hintergrund-News und Aktionsfehlerreferenzen"}}},
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.17","to":"0.4.18"},"kalender":{"to":"Prüft nach der Zwei-Tage-Verlegung jeden geeigneten Folgetag"},"zugriff":{"to":"Sitzung für die Admin-Vorschau nur bei Bedarf"}}},
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"0.4.16","to":"0.4.17"},"betrieb":{"from":"Echtzeit und beschleunigter Altmodus","to":"Ausschließlich Echtzeit mit regulärer Jobsteuerung"}}},
      {"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.15","to":"0.4.16"},"echtzeit":{"to":"Übernimmt den bestehenden Spielstand und zukünftige Originaltermine in den Echtzeit-Probebetrieb. Spielwelt und Tagesprogramm sind aus dem AdminCenter erreichbar."}}},
      {"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.14","to":"0.4.15"},"cron":{"to":"Separater zentraler Cron-Schlüsseltausch mit Bestätigung und geschütztem Kopierfeld während des Saisonprobelaufs."}}},
      {"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.13","to":"0.4.14"},"scheduler":{"from":"Virtuelle Fälligkeiten nach regulären Polling-Intervallen","to":"Ereignisbezogene Spiel-, Auslosungs- und Outbox-Fälligkeiten, persistente Restarbeit, getrennte Jobzustände und Laufdiagnose."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.12","to":"0.4.13"},"p0":{"to":"AdminCenter-Zugriff von öffentlicher Sperre getrennt; sichere technische Wiederaufnahme und sichtbar gemachte, beschleunigte Ausgangssaisonvorbereitung."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.11","to":"0.4.12"},"teststatus":{"to":"Eigene öffentliche Statusanzeige mit Prozentfortschritt und geschätzter Abschlusszeit; Leitstelle und Bereichsnavigation während des Testlaufs erreichbar."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.10","to":"0.4.11"},"bereinigung":{"to":"Bestätigte Bereinigung beendet offene, überholte Generatoraufträge unter gemeinsamer Sperre."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.9","to":"0.4.10"},"bereinigung":{"to":"Bestätigte Korrektur der beiden überbesetzten zweiten Ligen berücksichtigt auch importierte Vereine. Verbleibende Schutzgründe werden mit Vereinsnamen angezeigt."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.8","to":"0.4.9"},"kalender":{"to":"Verbindliche Termine aus der gemeinsamen Planung und 20 U19-Plätze je englischer und spanischer Staffel auch bei älteren Stammdaten."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.7","to":"0.4.8"},"teilnehmer":{"to":"Überzählige Ligazuordnungen über die Testwelt-Migration entfernen, die englischen und spanischen U19-Staffeln an die Profiliga-Sollgrößen angleichen und den Vorlauf im AdminCenter erneut prüfen."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.6","to":"0.4.7"},"kalender":{"to":"Pokalrunden, offizielle fmTV-Termine, internationale Vorschau ab Saison 2 und Plausibilitätsprüfung für überbelegte Profiligen."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.5","to":"0.4.6"},"umfang":{"to":"Vorprüfungen erneut prüfen und ungenutzte Berichte löschen. PlayerEvolution direkt bestätigen, beide Jugendstaffeln für Schweiz und Türkei berücksichtigen und offizielle fmTV-Auslosungen im vollständigen Testlauf verwenden."}}},{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"0.4.4","to":"0.4.5"},"vorpruefung":{"from":"Warten auf den Job Runner","to":"Ausgewählte Vorprüfung sofort im Testarchiv ausführen. In Edge und MariaDB 11.8.10 mit CSRF-Prüfung und unverändertem zweitem Warteauftrag geprüft."}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"0.4.3","to":"0.4.4"},"navigation":{"from":"Weiterleitung zur alten Testinstallation","to":"Installationsinterne Testwelt-Navigation mit Freigabestatus"}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"0.4.1","to":"0.4.2"},"umfang":{"to":"Schnelllauf für die Testwelt mit Datenbankfreigabe, direktem Paketfortschritt und Wiederaufnahme älterer Aufträge."}}},{"at":"2026-12-14","actor":"Codex","changes":{"version":{"from":"0.4.0","to":"0.4.1"},"umfang":{"from":"Standardzeit neben leeren Eingabefeldern","to":"Vorbelegte Liga- und Jugendtermine, dauerhafte individuelle Entwürfe und getrennte Herkunft der Eingaben"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"0.3.2","to":"0.4.0"},"umfang":{"from":"Vorprüfung einer manuell angelegten Ausgangssaison.","to":"Direkte Konfiguration, Vorschau, gebündelte Saisonvorbereitung im regulären Job Runner, nationale Teiltests, Status und Saisonvergleich."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"0.3.1","to":"0.3.2"},"umfang":{"from":"Zeitgesteuerte Ablaufsteuerung für reguläre Wettbewerbsjobs.","to":"Jugendspielwertungen und Marktwertentwicklung ab 0 Euro im Umfang der Mehrsaisonprüfung."}}},
      {"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":null,"to":"Testwelt-Anbindung, Ausgangssaison, Konfiguration, Hintergrund-Vorprüfung und Archiv"}}},
      {"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"0.1.0","to":"0.1.1"},"umfang":{"from":"Vorprüfung mit offenen Laufvoraussetzungen","to":"Systemmail- und WoltLab-Sperre, gemeinsame Dispatchsperre, Testzeit im Saisonwechsel und bei Award-Veröffentlichungen sowie zuschaltbarer regulärer Match-Einstieg für Hintergrundligen"}}},
      {"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"0.1.1","to":"0.2.0"},"umfang":{"from":"Vorprüfung und einzelne unter Testzeit nutzbare Funktionen","to":"Isolierter Saisonprobelauf mit persistenter Testzeit, fälligen Jobs, Pause, kontrolliertem Wiederanlauf und Abschlussverfolgung im AdminCenter"}}},
      {"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"0.2.0","to":"0.3.0"},"umfang":{"from":"Fünf Kernjobs im Saisonprobelauf","to":"Zusätzliche Fachjobs unter Spielweltzeit und datenbasierte Anzeige der Wettbewerbsergebnisse und technischen Laufzeit"}}},
      {"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"0.3.0","to":"0.3.1"},"freigabe":{"from":"Freigabe per Hosting-Variablen","to":"Direkte Freigabe der getrennten Datenbank im STRATO-TestAdminCenter mit MySQL- und MariaDB-Kennung"}}}
    ]
  },
  "rmd-help-center": {
    "title": "RMD Help Center & Support Desk",
    "category": "Medien & Community",
    "description": "Hilfeportal, neue Ticketansichten, verifizierter Gastkontakt und Redaktionsfunktionen im AdminCenter.",
    "status": "testing",
    "version": "2.0",
    "position": 198,
    "public": false,
    "updated": "2026-12-09",
    "priority": "high",
    "tests": "Lokale MySQL-Migration und Browserabnahme bei 1440, 768 und 390 Pixeln. Bestehende Tickets, ungelesene Antworten, Schließen, Archivieren und Wiedereröffnen, serverseitige Zugriffskontrolle, Kontextübernahme, Gastverifizierung über lokalen SMTP, einmalige Zugangslinks, geschützte Anhänge, interne Notizen, Datenschutzrollen, Wissensartikel, Störungshinweise, Ideenmoderation und Statistik geprüft. Am 09.12. volle Breite in Gast- und Manageransichten bei 390 bis 2560 Pixeln, Startansicht mit und ohne ungelesene Supportantwort sowie abhängige Unterkategorie lokal im Browser geprüft.",
    "next": "Produktivabnahme mit STRATO-Mailversand, Datenschutztext, Aufbewahrungsfrist und Freigabe der Berechtigten für Rechts- und Datenschutzanfragen. Automatische Statusprüfungen, weitergehende Fachrollen, Zusammenführung von Anfragen und vertiefte Objektauflösung sind offen.",
    "history": [{"at":"2026-12-08","actor":"Projektstand","changes":{"umfang":{"from":"Internes Support-Ticketmodul und SupportBot","to":"Help Center mit verifiziertem Gastkontakt, geschützten Anhängen und zentralem Support Desk"}}}]
  },
  "rmd-football-world": {
    "title": "Royal Football Index (RFI)",
    "homepage":{"group":"development","position":1,"title":"Royal Football Index","summary":"World Rankings, Reputation und Talentanalysen in einem eigenen Analyseportal."},
    "release":"public",
    "public_title":"Royal Football Index",
    "public_summary":"World Rankings, Reputation und Talentanalysen in einem eigenen Analyseportal.",
    "category": "Royal Football Index",
    "description": "Eigenständiges Analyseportal mit Observatory, Vereinsindex, Ligaindex, Länderindex, Managerindex, Reputation, Weltranglistenpunkten und Talent World. Nutzt die vorhandenen RMD-Berechnungen und archivierten Stände.",
    "status": "partial",
    "version": "0.3",
    "position": 201,
    "public": true,
    "updated": "2026-12-19",
    "priority": "high",
    "next": "Ausbau historischer Managerstände, Club- und Nationstrends, individueller Analysebeobachtungen und administrativer Index-Veröffentlichungen. Vollständige visuelle Abnahme, STRATO und mehrjährige Test-Season-Center-Läufe stehen aus.",
    "tests": "MySQL 8.0.44 und Browser: öffentliche Sichtbarkeit, Rückabwicklung, Regionalliga-Zuordnung, historische Wertungen, paralleler Archivabschluss, Medienzentrum, fmTV und 132 Szenarioläufe über jeweils zehn Saisons. Zehn zusammenhängende Testzyklen über die regulären Ereignishandler mit archivierten Ergebnissen. Integration lokal mit Navigation, Spielvorbericht, Karriere, Saisonfiltern und Browsergrößen 1920 und 390 Pixel geprüft. Erweiterung mit gewichteten Testwerten, archiviertem Aufstieg von Ligaebene 4 auf 1, Pressing und U21-Minuten sowie zwei parallelen Anmeldungen für einen freien Turnierplatz geprüft. Neues Dashboard und Unterseiten lokal bei 1920, 1280, 768 und 390 Pixeln geprüft. Archivierte Indexstände und vorzeitigen Zugriff auf gegnerische Taktiken mit Testspieldaten geprüft. RFI 0.1 auf MariaDB 11.8.10 mit wiederholbarer Migration, zwei Test-Saisonständen, unveränderlichen Kaderwerten, bestätigtem Aufstieg, Titelrekord und Transferdatenschutz geprüft. Interne Routen, Gastgrenze und Layout in Edge bei 390, 768 und 1440 Pixeln geprüft. RFI 0.2 zusätzlich mit Vergleichswerten aus fünf Pflichtspielen, Speicherung persönlicher Ansichten, Quellenrevision und Rücknahme, zwei verbundenen Archivständen in der Auswertung des Test Season Center und eindeutig zugestellter Titelmeldung bei zwei passenden Beobachtungen plus Wiederholung geprüft. RFI 0.3 auf MariaDB 11.8.10 und in Edge bei 390 und 1440 Pixeln geprüft. Observatory, Vereinsindex im Archiv, Reputationshistorie, Wettbewerb im RFD, alte Direktlinks sowie Einträge auf Startseite, Roadmap und Features geprüft.",
    "history": [
      {
        "at": "2026-12-07",
        "actor": "Projektstand",
        "changes": {
          "umfang": {
            "from": "Heute in FTG und öffentliche Ligaseite",
            "to": "Football World mit gemeinsamem öffentlichem und internem Einstieg"
          }
        }
      },
      {"at":"2026-12-07","actor":"Projektstand","changes":{"saisonbetrieb":{"from":"Dynamische Spielweltdaten und vorhandene Teilarchive","to":"Unveränderliche Saisonstände, automatische Saisonrückblicke und lokal geprüfter Mehrsaisonvergleich"}}},
      {"at":"2026-12-08","actor":"Projektstand","changes":{"integration":{"to":"Breiter interner Einstieg, World-Navigation, Heritage, Archiv-Observatory, Spielerkarriere in der Statistik und Data Hub mit Zu-null-Spielen"}}},
      {"at":"2026-12-08","actor":"Projektstand","changes":{"ausbau":{"from":"Ranglisten, Archivübersicht und Veranstaltungshinweise","to":"Gewichteter Club Power Index, Taktik- und Talent-Saisonvergleich, sieben Dynastietypen sowie Community-Cups mit Anmeldung und AdminCenter"}}},
      {"at":"2026-12-08","actor":"Projektstand","changes":{"layout":{"from":"Zwei globale Tabreihen, Heritage-Banner und Modulkacheln","to":"Einzelne World-Navigation, kompaktes Dashboard, gemeinsame Analyse und Heritage, Einbettung in bestehende Spiel- und Profiloberflächen"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"umfang":{"from":"Interne Football World mit Saisonrückblick","to":"RFI-Grundstand mit chronologisch verknüpften Kadern, Karrieren, Ligabewegungen und archivierten Titeln"},"status":{"from":"testing","to":"partial"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"0.1","to":"0.2"},"umfang":{"from":"Saisonarchiv und verknüpfte Chroniken","to":"Spielervergleich, Talentfilter, Mein RFI, revisionsgesicherte Historienpflege und Archivdiagnose in Testläufen"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"0.2","to":"0.3"},"umfang":{"from":"Gemeinsame Football-World-Navigation für Analysen und Datenbank","to":"Eigenständiger Royal Football Index. Profile, Transfers und Saisonchroniken gehören zur Royal Football Database."}}}
    ]
  },
  "royal-football-database": {
    "title":"Royal Football Database (RFD)",
    "category":"Royal Football Database",
    "description":"Eigenständiges Fußballportal für Spieler, Vereine, Wettbewerbe, Transfers, Leistungen, Marktwerte, Vergleiche, Titel und Saisonarchive. Nutzt die bestehenden Spielwelt- und Archivdaten von Royal Matchday.",
    "status":"partial",
    "version":"0.6",
    "position":202,
    "public":true,
    "release":"public",
    "public_title":"Royal Football Database",
    "public_summary":"Spieler, Vereine, Transfers und die Fußballgeschichte von Royal Matchday in einer eigenen Datenbank.",
    "homepage":{"group":"development","position":2,"title":"Royal Football Database","summary":"Die Fußballdatenbank für Spielerprofile, Transfers und historische Saisons."},
    "updated":"2026-12-19",
    "priority":"high",
    "next":"Ursprungsauftrag, Korrekturaufträge und der Manager-Datenbank-Auftrag bleiben maßgeblich. Vollständiges CompetitionCore-Register, weiterführende Leistungsfilter und Mannschaftsebenen, belegbare Auf-/Abstiegs- und Titelzuordnung zum Gewinnzeitpunkt, vollständige persönliche Auszeichnungen, Transfer- und Medienzuordnung, historische Ligen je Amtszeit, erweiterte Rekorde, AdminCenter-Datenqualitätsprüfung sowie die fünf simulierten Saisons und STRATO-Abnahme bleiben offen.",
    "tests":"Lokale Integration mit MariaDB 11.8.10 und Edge bei 390 und 1440 Pixeln. RFI- und RFD-Routen, alte Direktlinks, Gastzugriff, geschützte Profildaten und Transferdetails, Ligatabelle, historischer Profikader, gespeicherter Spielervergleich sowie Startseite, öffentliche Roadmap und Features geprüft. RFD 0.4: Profilkopf, Positionsdarstellung, Marktwert-Reiter, Leistungsdaten, Suchfilter und gruppierte Wettbewerbe in Edge bei 390 und 1440 Pixeln geprüft. RFD 0.5: In Edge bei 390 und 1440 Pixeln mit MariaDB 11.8.10 archivierte Vereins- und Ligaprofile samt Kaderreitern, zwölf Flaggen auf der Nationenkarte, Marktwert-Liniendiagramm mit historischen Daten und Zeitraumlinks, mehr als acht zentrale Spielerattribute sowie RFI-Verlinkungen geprüft. RFD 0.6: Lokale MariaDB-/Edge-Prüfung bei 390 und 1440 Pixeln: aufklappbare Managerhistorie, Rückkehr zum früheren Verein mit drei Amtszeiten, wiederholte Übernahme, fünf gespeicherte Pflichtspiele, acht Profilreiter, kombinierte Managerfilter, Vereins-Managerhistorie sowie Rückennummer und Flagge. Die vollständige fachliche Langzeitprüfung steht noch aus.",
    "history":[{"at":"2026-12-19","actor":"Codex","changes":{"umfang":{"from":"Datenbank unter Football World und RFI","to":"Eigenständige Royal Football Database mit eigener Route und bestehenden Daten- und Archivdiensten"}}},{"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"0.3","to":"0.4"},"umfang":{"to":"Profilkopf, Positionsfeld, Marktwertentwicklung, Spieler-Unterseiten, getrennte Nationalitäts- und Liga-Suche, gruppierte Wettbewerbe und Portalnavigation nach UI-Referenzen."}}},{"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"0.4","to":"0.5"},"umfang":{"to":"Eigenständige Vereins- und Ligaprofilnavigation, gruppierte Kader, zentrale Attributkategorien, interaktiver Marktwertverlauf, Wettbewerbsgrafiken aus vorhandenen Bildbeständen und Zwölf-Nationen-Karte."}}},{"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"0.5","to":"0.6"},"umfang":{"to":"Zentrale Wettbewerbslogo- und Flaggenanzeige, Rückennummer im Spielerprofil, Managerübersicht und Karriereprofile mit dokumentierten Amtszeiten, Spielzuordnungen und gemeinsamen Vereinshistorien."}}}]
  },
  "rmd-football-world-matchday": {
    "title": "RMD Matchday Center",
    "category": "RMD Football World",
    "description": "Sechs eigenständige Ansichten im bestehenden Spielvorbericht mit Spielkopf, Form und Saisonvergleich, beobachteten Formationen, Begegnungshistorie, Spielerprofilen und eigener Spielvorbereitung.",
    "status": "testing",
    "version": "2.0",
    "position": 202,
    "public": false,
    "updated": "2026-12-08",
    "priority": "high",
    "tests": "Sechs Tabs im Browser bei 1440, 768 und 390 Pixeln mit lokaler MySQL-Testdatenbank geprüft. Direktlinks, Browserhistorie, Filter, lokale Bildquellen, Profillinks, Reserve- und Jugendspiel sowie Vorbereitungsdaten für Gäste geprüft.",
    "next": "Abnahme auf TestWS mit echten Vereinswappen, Spielerbildern und vollständigen Spielständen. Live-Übergang unter realer Simulation prüfen. Räumliche Ereignisanalyse und vertiefte Validierung der eigenen Vorbereitung bleiben offen."
  },
  "matchday-editorial-reports": {
    "title":"Spieltagsberichte 2.0",
    "category":"Medien & Community",
    "description":"Vor- und Nachberichte auf den bestehenden Liga-News-Routen mit einem gemeinsamen Berichtsrumpf für Spielwelt und Forenbridge. Vertikale Begegnungskarten, Ligaleiterentwürfe sowie interne Vorschauen mit fiktiven oder gespeicherten Begegnungen.",
    "status":"partial",
    "version":"2.0.3",
    "position":206,
    "public":true,
    "release":"public",
    "public_title":"Spieltagsberichte 2.0",
    "public_summary":"Vor- und Nachberichte mit allen Begegnungen, vollständigen Texten und Tabellen auf einer Seite.",
    "homepage":{"summary":"Alle Begegnungen eines Spieltags mit eigenem Bericht, Kennzahlen und Tabelle."},
    "updated":"2026-12-20",
    "priority":"high",
    "tests":"MariaDB 11.8.10 mit leerer Spielwelt: Testeditor mit fiktiven Teams, Textformatierung, Admin-News-Kacheln mit direktem Zugriffsschutz, wiederholbare Anlage und sitzungsbezogene Löschung. Edge bei 390 und 1440 Pixeln: öffentlicher Roadmap-Eintrag, Original-Berichtsdetail mit Vereinswappen, neun Begegnungen, langem Ligaleitertext, Tabelle und Folgespieltag. Testforum ohne private Board-Konfiguration blockiert. 2.0.3: gemeinsame Zweispalten-Vorschau im regulären Ligaleiter-Editor, individuelle Überschrift und Text im Browser bis zur Berichtsvorschau, farbige Tabellenform sowie Kontext des Torschützen im fiktiven Highlight geprüft.",
    "next":"STRATO und privates WoltLab-Testboard abnehmen. Testverwaltung mit dauerhaften Berichten und synchronisierter Forenlöschung, alle geforderten Szenarien und Wettbewerbe, vollständige redaktionelle Abnahme und Fristen samt Wiederanlauf bei Teilfehlern ergänzen.",
    "history":[{"at":"2026-12-20","actor":"Codex","changes":{"umfang":{"from":"Getrennte Liga-News- und Forenlayouts mit Seitenleiste","to":"Ein gemeinsamer vertikaler Berichtsrumpf mit allen Spielen und einer internen Vorschau im bestehenden AdminCenter"}}},{"at":"2026-12-20","actor":"Codex","changes":{"umfang":{"from":"Interne Vorschau mit bestehenden Begegnungen","to":"Fiktiver Spieltag im AdminCenter und in der Startseitenvorschau, öffentlicher Roadmap-Kurztext"}}}]
  },
  "rmd-football-world-world-center": {
    "title": "World Center, World Atlas und World Monitor",
    "category": "Royal Football Database",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 202,
    "description": "Kennzahlen aus der Spielwelt, verlinkte lokale Karte, Meldungen, Ligarangliste und Reputationsveränderungen.",
    "next": "Kartentest auf Desktop, Tablet und Mobilgerät. Produktive Datenmenge und Aktualität prüfen."
  },
  "rmd-football-world-profiles": {
    "title": "Nationen, Wettbewerbe und Vereinswelt",
    "category": "Royal Football Database",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 203,
    "description": "Länder-, Liga- und Vereinsprofile mit Filtern, realen Daten und Verlinkung zu bestehenden Detailseiten.",
    "next": "Erweiterte Vereinsentwicklung, ClubDNA und Wettbewerbsdetails ausbauen.",
    "tests": "Jugendprofil und Profiprofil nutzen dieselbe Spielervorlage. Lokal wurden Jugendprofil-Links, Profilaktionen, öffentliche Basisdaten sowie Flaggen und gerundete Kaderwerte gerendert. Abnahme im STRATO-System offen."
  },
  "rmd-club-center": {
    "title": "Royal Matchday Club Center 2.0",
    "category": "RMD Football World",
    "status": "testing",
    "version": "2.1",
    "public": true,
    "homepage":{"title":"Club Center mit Vereinsmuseum und Managerhistorie","group":"development","position":1,"date":"2026-12-14","summary":"Das Vereinsprofil bekommt farbige Kaderstatus-Symbole, eine Managerhistorie mit Pflichtspielbilanzen und ein Museum für die sportliche Vereinsgeschichte."},
    "updated": "2026-12-14",
    "priority": "high",
    "position": 203,
    "description": "Vereinsdashboard mit sieben Bereichen. Profis, Reserve und Jugend nutzen eine gemeinsame Kaderansicht. Die Jugend zeigt Top-Nachwuchsspieler und veröffentlichte Entwicklungsschritte. Die Reserve zeigt ihre nächsten und letzten Spiele. Das Vereinsprofil nutzt die volle Breite, zeigt Landesflaggen und Ligalogos und ergänzt die Historie mit vorhandenen Bildern. Manuelle Managerwechsel aus der Vereinsverwaltung erscheinen in der Managerhistorie. Das Club Center bindet Spielbetrieb, ClubDNA, Fans, Stadion, Vereinsgelände, Historie, Museum, Vereinsnews und Vereinsvergleich ein. Historische Kaderstände werden zum Ligaauftakt, zur Winterpause und beim Saisonabschluss über die bestehenden Hintergrundprozesse erfasst.",
    "next": "Vollständigen Test-Season-Center-Lauf über fünf Saisons und STRATO-Abnahme durchführen. Saisonübergreifende Vergleichsdiagramme, belegte historische Trikotbestände und zusätzliche Auszeichnungs- und Legendenquellen ausbauen.",
    "tests": "Alle Club-Center-Ansichten lokal auf MySQL 8.0 mit Twig gerendert. Vereinsroute, Vereins- und News-Sichtbarkeit, Profi- und Jugendstatistik, Kaderfelder, Chronik und Museum geprüft. In fünf isoliert erzeugten Folgesaisons getrennte Kaderstände und idempotente Startaufzeichnung am Anstoß geprüft. Edge-Prüfung bei 390, 768 und 1.440 Pixeln mit Altlinks, Kadersuche, Positionsfilter, Sortierung und Kartenansicht. Vollbreiten-Parameter, Flagge, Ligawappen und Historienbilder geprüft. MySQL 8.0 prüft manuelle Zuweisung, Wechsel, Rückkehr, managerlose Phasen, den Ausschluss von Freundschaftsspielen, Elfmeterschießen, Titelzuordnung, das kuratierte Museum und die Erhaltung alter Chronikdaten. Edge prüft Sammlungswechsel bei bestehendem Vereinsheader, Exponatdetails und Managersortierung."
  },
  "rmd-football-world-reputation": {
    "title": "Ligareputation und nationaler Football Index",
    "category": "Royal Football Index",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 204,
    "description": "Gemeinsame WorldDynamics-Wertungen mit historischen Gewichten, nachvollziehbarem Index und eigenständiger Wertung je Regionalliga.",
    "next": "Vollständigen Saisonwechsel, Auf- und Abstiege und Wirkung auf Folgesysteme produktionsnah prüfen."
  },
  "rmd-football-world-rankings": {
    "title": "World Rankings und Talent World",
    "category": "Royal Football Index",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 205,
    "description": "Der Club Power Index gewichtet Ergebnisse, Kaderwert, internationale Leistungen, Form und Konstanz. Das Observatory vergleicht Formationen, Spielstile, Pressing, Altersgruppen, U21-Einsatzzeiten und Akademieübernahmen.",
    "next": "TestWS-Saisonabnahme mit realen internationalen Pflichtspielen und dokumentierten Akademieübernahmen."
  },
  "rmd-football-world-markets": {
    "title": "Global Markets und Football Economy",
    "category": "Royal Football Database",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 206,
    "description": "Saisonbezogene öffentliche Transferströme und aktuelle Kaderwerte. Manager sehen erfasste Ablösen.",
    "next": "Historische Marktwert-Snapshots, belastbare Länderzuordnung zum Transferzeitpunkt und Wirtschaftstrends ergänzen."
  },
  "rmd-football-world-comparison": {
    "title": "World Comparison",
    "category": "Royal Football Database",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 207,
    "description": "Nationen, Ligen, Vereine und abgeschlossene Saisons anhand verfügbarer Kennzahlen vergleichen.",
    "next": "Mehrjahresvergleiche und quantitative Datenqualität auf dem TestWS prüfen."
  },
  "rmd-football-world-live": {
    "title": "World Live und World Timeline",
    "category": "RMD Football World",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 208,
    "description": "Spiele, vollzogene Transfers, veröffentlichte Awards, Titel und Ligareputation aus vorhandenen Quellen.",
    "next": "Personalisierung, redaktionelle Freigaben und zusätzliches Routing bedeutender Ereignisse weiterentwickeln."
  },
  "rmd-football-world-history": {
    "title": "Records und World History",
    "category": "Royal Football Database",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-19",
    "priority": "normal",
    "position": 209,
    "description": "Saisonchronik und Bestmarken aus archivierten Wertungen, Spielen und bestätigten Transfers. Heritage erkennt sieben Dynastietypen, einschließlich Aufstiegsmärchen und Managerären, über zusammenhängende archivierte Saisons. Die Vereinsakte speichert Tabellenplatz, Kaderwert und Infrastruktur. Private Buchungssummen und Budget werden gesondert archiviert. RFI ergänzt ab Migration 202612190002 Profikader, Managerzuordnung, Spieler-ID bei archivierten Transfers und die Verknüpfung bestätigter Ligabewegungen mit Vereinsakte und Saisonarchiv. Redaktionelle Ergänzungen werden in der vorhandenen Vereinschronik gespeichert. Quellen, Korrekturen und Rücknahmen bleiben im AdminCenter nachvollziehbar.",
    "next": "Auf der vollständigen Testspielwelt vor und nach dem Saisonwechsel verifizieren. Vorhandene Altsaisons behalten ihre Historie. Fehlende alte Kader werden nicht rekonstruiert."
  },
  "rmd-football-world-integrations": {
    "title": "Medienzentrum, fmTV, Awards und fmPad",
    "category": "RMD Football World",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 210,
    "description": "Öffentliche Spotlight-Artikel, freigegebene Awards und kompakte fmPad-Ansicht. Der Saisonabschluss veröffentlicht pro Saison einen Bericht und bei aktiviertem offiziellem fmTV einen grafischen Rückblick.",
    "next": "Sichtbarkeit und Produktion des Rückblicks in den aktivierten Medienkanälen der Testspielwelt prüfen. Gefolgte Wettbewerbe bleiben im bestehenden fmPad-Favoritensystem."
  },
  "rmd-football-world-administration": {
    "title": "Öffentliche Darstellung und AdminCenter",
    "category": "RMD Football World",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 211,
    "description": "Gastansicht für freigegebene Spielweltdaten, Sichtbarkeit im AdminCenter umschaltbar, Datenstand im Technology Center.",
    "next": "Berechtigungen im vollständigen AdminCenter, Laufzeit bei großen Spielwelten und redaktionelle Administration abnehmen."
  },
  "rmd-football-world-automation": {
    "title": "Simulation Lab und Season Scheduler",
    "category": "RMD Football World",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 212,
    "description": "WorldDynamics und Season Scheduler erfassen Saisonstände vor Ligawechseln. Das Simulation Lab vergleicht sechs Szenarien und zwei Ligapfade über bis zu zehn Saisons mit den regulären Bewegungsgrenzen.",
    "next": "Vorhandene Balancingwerte mit realen Testspielwelt-Daten nachkalibrieren. Die Simulation verändert keine produktiven Spielweltdaten."
  },
  "rmd-football-world-community-cups": {
    "title": "RMD Community Cups",
    "category": "RMD Football World",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-08",
    "priority": "normal",
    "position": 215,
    "description": "Terminierte Turniere mit Regeln, Vereinsanmeldung und Rücktritt, begrenzten Plätzen, Teilnehmerverwaltung und veröffentlichten Ergebnissen im bestehenden Community-Bereich der Football World.",
    "next": "Migration 202612080001 auf TestWS ausführen und einen veröffentlichten Cup mit mehreren Managerkonten abnehmen.",
    "history": [{"at":"2026-12-08","actor":"Projektstand","changes":{"umfang":{"to":"Anmeldeworkflow und Verwaltung im AdminCenter integriert"}}}]
  },
  "rmd-football-world-acceptance": {
    "title": "Langzeitsimulation und produktive Abnahme",
    "category": "RMD Football World",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "position": 213,
    "description": "Lokale Abnahme der Mehrsaisonläufe abgeschlossen. Die Abnahme auf einer freigegebenen Test- oder Produktivkopie steht aus.",
    "next": "Migration, Zeitfenster und Medienfreigaben mit einem vollständigen Spielstand prüfen. Produktive Freigabe und erster tatsächlicher Saisonabschluss stehen aus."
  },
  "match-engine": {
    "title": "Match-Engine",
    "homepage": {"title": "Match-Engine-Balancing und Liveticker-Texte", "integrated_group": "development", "position": 20, "summary":"Wir stimmen Spielverläufe und die dazu passenden Liveticker-Szenen gemeinsam ab."},
    "category": "Match-Engine & Spieltag",
    "description": "Die Simulation berechnet Spielverläufe, Tore, Zweikämpfe und weitere Szenen aus Aufstellungen, Taktik und Spielerdaten.",
    "status": "integrated",
    "version": "0.4.21",
    "position": 20,
    "public": true,
    "updated": "2026-12-22",
    "priority": "high",
    "next": "Abschlusszonen, Ergebnisse, Standards, Außenseiterquote und Pressing mit größeren Stichproben auf STRATO abnehmen. Spielfluss und Kalibrierung über mehrere Saisons weiter prüfen.",
    "tests": "0.4.21: MariaDB 11.8.10: vereinsbezogener Reserve-Ausschluss, vierstündige Trace-Aufbewahrung, Schutz laufender und noch nicht vollständig präsentierter Spiele, bereinigte abgeschlossene Laufzeitstände und verifiziertes privates Archiv ohne Runtime-Checkpoint geprüft. Transparente Kompression aller drei Match-Payloadspalten lokal auf MariaDB 11.8.10 bestätigt, einschließlich unveränderter Lesbarkeit und wiederholbarer Wartung. STRATO-Abnahme und Mehrsaison-Speicherentwicklung offen. Isolierte Läufe mit beiden Match-Engines im Simulation Lab geprüft. Der Zielvergleich weist Abweichungen bei Toren und Standards aus. Eine kontrollierte Situation bestätigt den seltenen Distanzabschluss aus der vordersten Mittelfeldzone bei passender Tactics-V2-Anweisung und freiem Schussweg. Eine geduldige Anweisung lässt dort Pass oder Ballführung folgen. Drei echte Traces bestätigen die Zählung der Abschlusszonen und ein gesonderter Test die Einfachzählung nach Torlinienprüfung. Distanzabschluss mit eingeübter früher Anweisung, Torschusszählung bei Aluminium und alle sechs räumlichen Match-Szenarien im lokalen Lab geprüft. Ausgeglichen (100 Spiele): 2,56 Tore und 31,38 Abschlüsse pro Spiel, sieben 0:0, vier häufigste Ergebnisse 46 %, Standardtoranteil 29,7 %. Ohne Heimvorteil (100): 43 Heim- und 33 Auswärtssiege. Favorit (100): sechs Außenseitersiege. Nachanpassung lokal (100 Spiele je genanntem Szenario): Ausgeglichen 2,42 Tore, 29,01 Abschlüsse, neun 0:0 und 28,1 % Standardtore. Neutral 42 Heim- und 32 Auswärtssiege. Favorit 78 Siege, 18 Remis, vier Außenseitersiege. Pressing nach Anpassung 37 zu acht Siegen in 60 Spielen. Zwei STRATO-Referenzläufe zeigten null Abseitsereignisse im ausgeglichenen Szenario. Bewegungsgrenze und Anspielgewicht überarbeitet. Lokal 78 tatsächliche Abseitsereignisse in 100 ausgeglichenen Partien und 69 in 30 Pressing-Partien. 32 VAR-Prüfungen in den 100 ausgeglichenen Partien, davon rund 1,6 % öffentliche Torprüfungen bezogen auf alle Tore. STRATO-Nachmessung und Zielhäufigkeit bleiben offen. Die räumliche Engine führt Einwürfe als regelgebundenen Neustart aus. Reichweite, direkte Annahme und tatsächlicher Gegnerkontakt bestimmen die aufgelöste Aktion. Alle sechs Einwurf-Ausgänge in 42 lokalen Partien über sieben Szenarien beobachtet. Das Journal dokumentiert jetzt bestätigte Passketten, Strafraumeintritte, Torwart-Eröffnungen, Gegenangriffe, den Grund einer knappen Torüberprüfung und Aluminiumkontakte bei Strafstößen. Version 2.9 berücksichtigt den eingestellten Heimvorteil bei der Abschlussverwertung im offenen Spiel und protokolliert den Zuschlag. Ziel für ausgeglichene Paarungen sind rund vier Prozentpunkte Abstand zwischen Heim- und Auswärtssiegen. Standards werden in der neuen Kalibrierung unverändert gewertet. Bei gleichen Ankunftszeiten am zweiten Ball entscheidet zwischen den beteiligten Teams ein gleichverteilter Spielzugriff, damit die kleinere Datenbank-ID keinen Heimvorteil erzeugt. Die abschließende lokale Messung mit 1.000 ausgeglichenen Partien lag bei 3,4 Prozentpunkten Abstand zwischen Heim- und Auswärtssiegen. Die STRATO-Messung mit den dortigen Einstellungen bleibt offen.",
    "history": [{"at":"2026-12-22","actor":"Codex","changes":{"umfang":{"to":"Zeitlich begrenzte Profispiel-Traces und regelmäßige Laufzeitbereinigung"}}},{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":"Abschlüsse aus dem vordersten Mittelfeld nur im Legacy-Pfad","to":"Situative Distanzabschlüsse auch mit passender Tactics-V2-Anweisung und Auswertung nach Zone und Entfernung"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Erste Freigabe situativer Distanzabschlüsse","to":"Erweiterte Abschlusswahl, abgeschwächte Stärkefaktoren, symmetrische Laborrollen und keine zweite Torverlosung bei Torlinienprüfung"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Unterstützende Angreifer suchen durchgehend die sichere Seite der Abseitslinie","to":"Situative Tiefenläufe können die Linie vor der Passabgabe überschreiten"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Einwurfmarkierung vor dem nächsten Pass","to":"Einwurfausführung mit kurzer und langer Reichweite sowie tatsächlichem Ausgang der Ballannahme"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Teilweise allgemeine Angaben im Ereignisjournal","to":"Explizite Passketten, Strafraumeintritte und Entscheidungsgründe aus dem räumlichen Modell"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Heimvorteil in der allgemeinen Stärke","to":"Einstellungsabhängiger Heimvorteil im räumlichen Modell und Journalbelege für Eckballursachen und zweite Bälle"}}}]
  },
  "liveticker": {
    "title": "Liveticker & Spielstatistiken",
    "category": "Match-Engine & Spieltag",
    "description": "Der Liveticker begleitet Spiele mit Spielereignissen. Nach dem Spiel stehen Team- und Spielerstatistiken zur Verfügung.",
    "status": "integrated",
    "version": "",
    "position": 25,
    "public": true,
    "updated": "2026-12-13",
    "priority": "normal",
    "next": "Ticker-Mischung, Anbindung der Spezialkategorien und Journal-Schreibzugriff nach Migration 202612020012 mit neuen Partien und produktivem Textbestand auf STRATO abnehmen.",
    "tests": "MySQL: aktuelle Textzeilen ergänzt, eigene aktive Zeilen erhalten und Journalfehler geprüft. Drei echte Traces bestätigen aufgezeichnete Dribblings, VAR und Aluminium unabhängig von den Textkategorien. Wiedergabe einzelner Originalereignisse prüft sichtbare Dribblings und abgefangene Pässe, begrenzte Wiederholung einfacher Abschlüsse nach Wiederaufnahme sowie sichtbare Tore und Paraden. Gezielte Tests unterscheiden VAR-Prüfung, Entscheidung und Kartenprüfung sowie Pfosten und Latte anhand der dokumentierten Fakten. Acht Qualitätsspiele mit 11.398 lokalen Varianten bestätigten veröffentlichte Formations-, Druck-, Latten- und Pfostentexte und identische Ergebnisse zum reinen Ergebnismodus. Gezielter VAR-Test bestätigt zehn öffentliche Meldungen für 110 belegte Grenzfälle sowie null ohne Beleg und beim direkten Einwurf. Auf MariaDB wurden 52 allgemeine Abseitsvarianten, je 50 Steilpass- und Flankenvarianten sowie 50 Elfmeter-VAR-Prüfungstexte einzeln im passenden Kontext ausgegeben. Vollständige Abdeckung aller Familien bleibt offen. Dribbling, verlorenes Dribbling, Zweikampf und Sprintduell lieferten im lokalen 20-Spiele-Qualitätslauf passende und ausgegebene Varianten. Harte Textkontexte werden bei der Kandidatenauswahl angewendet. Varianten mit unbelegten Spielerrollen bleiben in diesen vier Kategorien ausgeschlossen. Alle 24 aktiven Texte der sechs Einwurf-Unterarten wurden im gezielten Einzeltest und beim Abspielen regulär simulierter Einwurfszenen ausgegeben. Ein abgefangener Einwurf beziehungsweise ein verlorenes Duell erfordert den passenden Journalbeleg. In Version 2.8 Zuordnung für direkte Freistöße, gehaltene und verschossene Strafstöße, Elfmeterschießen, Passketten, Abseits im Konter oder nach Kombination, Torwart-Eröffnung, Cutbacks, ruhigere Spielphasen und Abseitsprüfung durch den VAR korrigiert. Gezielte Positiv- und Negativfälle sowie Replay der drei Spiel-Traces geprüft. Version 2.9 erfasst belegte Eckballfolgen, zweite Bälle, direkte Abpraller, VAR-Elfmeter, Sprintduell-Ausgänge und die Rückkehr nach einer Behandlung. Zusätzlich ist der Wetterbeobachter im Lab angeschlossen. Die vollständige Abnahme aller Auslöser und Textvarianten bleibt offen.",
    "history": [{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":"Texthäufigkeit als Hinweis auf fehlende Ereignisse","to":"Nachweis aus dem Ereignisjournal und mehr Raum für belegte Dribblings und abgefangene Pässe"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"VAR mit generischem Familienrückfall und seltene redaktionelle Spielflussmeldungen","to":"VAR-Thema und Urteil getrennt, belegte Spielphasen und Taktikbeobachtungen im räumlichen Pfad sowie sichtbare Einwürfe bei längerer Pause"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Pauschale Abseitsfamilien und Auswahl aus dem oberen Teil der Kandidatenliste","to":"Passursache für Abseits-Unterkategorien, VAR-Merkmale für Elfmeterprüfungen und Auswahlchance bis zum Ende der Rangliste"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Allgemeine Dribblings, Zweikämpfe und Sprintduelle teils ohne erreichbare Texte","to":"Belegte Duellrollen und Kategorien sowie wirksame harte Auswahlkontexte"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Einwurf nur als Spielfortsetzung","to":"Sechs Familien für abgeschlossene Einwurfszenen, 24 einzeln geprüfte Textvarianten und Testfälle im Simulation Lab"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Registrierte Kategorien ohne belegte Zuordnung","to":"Zuordnung ausgewählter Familien aus belegten Szenen einschließlich Standards, Umschalten, Kombinationsangriffen und VAR-Abseitsprüfung"}}},{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Eckball und Abpraller teilweise nur im allgemeinen Spielkontext","to":"Auswahl nach belegtem Auslöser bei Eckbällen, Abprallern, Behandlung und VAR-Strafstößen"}}}]
  },
  "spielanalyse": {
    "title": "Taktische Spielanalyse 2.0",
    "category": "Match-Engine & Spieltag",
    "description": "Die Spielanalyse erklärt taktische Beobachtungen und macht sie nach dem Abpfiff nachvollziehbar.",
    "status": "integrated",
    "version": "2.1.6",
    "position": 30,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Abdeckung verschiedener Wettbewerbe und ungewöhnlicher Spielverläufe prüfen.",
    "tests": "MatchTacticalAnalysisV2Service und MatchTacticalExplanationService sind im Archiv vorhanden."
  },
  "ki-trainer": {
    "title": "Taktische KI-Analyse",
    "category": "Match-Engine & Spieltag",
    "description": "Taktische Auswertung und Hinweise zur Unterstützung von Trainerentscheidungen.",
    "status": "integrated",
    "version": "",
    "position": 35,
    "public": false,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Abgleich des vollständigen Funktionsumfangs im Spiel und seiner Abhängigkeiten.",
    "tests": "Migration 202608100009_tactical_ai_analytics.sql und taktische KI-Analyse im Projekt. Eigenständiger Trainerumfang noch abzugrenzen."
  },
  "taktik": {
    "homepage": {"title":"Einheitliche Jugendaufstellung","group":"complete","date":"2026-12-13","position":5,"summary":"Jugendteams nutzen dieselbe Aufstellungsansicht wie die Profis."},
    "title": "Aufstellung & Taktikzentrale 2.0",
    "category": "Taktik & Training",
    "description": "Formationen, individuelle Anweisungen und Matchpläne geben dir Kontrolle über die Ausrichtung deines Teams.",
    "status": "integrated",
    "version": "2.0",
    "position": 40,
    "public": true,
    "updated": "2026-12-22",
    "priority": "normal",
    "next": "Gegenprobe mit Echtzeit-Wechseln und bestehenden Aufstellungsvorlagen.",
    "tests": "0.4.20: STRATO-Fehlerreferenz 8DADDC0F weiterhin offen; aktuelle Serverdiagnose erforderlich. 0.4.19: Profiaufstellung über echte HTTP-Aktion gespeichert; STRATO-Fehlerreferenz ergänzt. FormationModel, TacticalSystemService und Taktikmigrationen vom 17. und 18.11.2026. Jugend und Profis verwenden dieselbe Aufstellungsansicht. Lokal mit gerenderten Vorlagen und in Edge auf getrennte Speicheraktionen, Match-IDs, Trainersteuerung und wechselbare Taktik-Tabs geprüft. Speicherung im STRATO-Spielbetrieb steht zur Abnahme aus."
  },
  "training": {
    "title": "Trainingszentrale 2.0",
    "category": "Taktik & Training",
    "description": "Trainingsplanung, Belastung, Regeneration und Spielvorbereitung greifen ineinander.",
    "status": "integrated",
    "version": "2.0.1",
    "position": 50,
    "public": true,
    "updated": "2026-12-09",
    "priority": "normal",
    "next": "Belastungswerte, Regeneration und Job-Ausführung über mehrere Wochen testen.",
    "tests": "MySQL-Test für Belastungspause unter 35 Frische und vier Punkte bei geplanter Regeneration. Dieselbe Einheit wird bei Wiederholung nicht doppelt gebucht. Status und Sichtbarkeit im Profil geprüft.",
    "history": [{"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.0.1"},"regeneration":{"from":"Einheitliche Regeneration im Mannschaftstraining","to":"Stark erschöpfte Spieler pausieren bei belastenden Einheiten und erhalten bei geplanter Regeneration mindestens vier Frischepunkte."}}}]
  },
  "kader": {
    "title": "Kader, Profile & Verträge",
    "category": "Kader & Spielerentwicklung",
    "description": "Profis, Reserve und Jugend lassen sich verwalten. Spielerprofile zeigen Daten und Vertragsinformationen.",
    "status": "integrated",
    "version": "",
    "position": 60,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Vereinswechsel und saisonübergreifende Verträge mit älteren Datensätzen prüfen.",
    "tests": "Kader- und Profilansichten, Vertragsaktionen und Reserve-/Jugendmodule im Archiv vorhanden."
  },
  "rmd-testweltgenerator": {
    "title": "Testwelt-, Vereins- und Spielergenerator",
    "category": "Kader & Spielerentwicklung",
    "description": "Testvereine mit Profi- und Jugendkadern in einer Liga oder in allen eingerichteten Ligen ergänzen. Synthetische Profis für einen Verein oder alle aktiven Vereine der ausgewählten Ligen generieren. Die Vorschau berechnet konkrete Datensätze ohne Änderungen an der Spielwelt oder Auftragswarteschlange. Nach der Freigabe übernimmt der Job Runner die bestätigten Pakete. Der Schnelllauf verarbeitet Vereine, Profi- und U19-Kader direkt im Vereinsgenerator oder im Test Season Center in Paketen. Auf Installationen ohne gesonderte Testfreigabe ergänzt er neue Vereine sowie leere oder vollständig generierte Kader und schützt Fremddaten. Liga-Sollgrößen und vorhandene Kader werden berücksichtigt. Jugendkader erhalten Alters- und Nachwuchsprofile sowie eine eigene Kaderanalyse. Der gezielte Austausch markierter Testjugend vor Testbeginn erhält Vereinszuordnungen und Spieler-IDs.",
    "status": "testing",
    "version": "2.2.2",
    "position": 64,
    "public": false,
    "updated": "2026-12-20",
    "priority": "high",
    "next": "Fünf-Saisons-Abnahme auf STRATO mit Spielerentwicklung, Übergängen in den Profikader, Marktwerten und Youth League. Vor dem Teststart können eindeutig gekennzeichnete Testjugendkader über eine bestätigte Vorschau ersetzt werden.",
    "tests": "2.2.2 in Edge und MariaDB 11.8.10 ohne gesonderte Testfreigabe geprüft. Direkter Start, 18 neue Vereine, 468 Profis und 432 U19-Spieler, Ergänzung eines Testkaders, Schutz eines Fremdkaders, Wiederholung, CSRF und Ablehnung eines alten Auftrags mit weitergehender Freigabe geprüft. 2.2.1 in Edge direkt über Alle eingerichteten Profiligen gestartet und bis zum Abschluss verfolgt. MariaDB 11.8.10 verarbeitete 1.330 Auftragspositionen und speicherte 1.190 Vereine, 34.472 Profis und 31.920 U19-Spieler. 2.2.0 lokal mit MariaDB 11.8.10: 22 Profiligen, 410 Vereine, 10.660 Profis und 9.840 U19-Spieler. Nach Wiederaufnahme eines Altauftrags ergänzte der Schnelllauf 409 Vereine und einen bestehenden Kader in 115 Sekunden über HTTP. Sollgrößen, Herkunft, Wiederholung, CSRF und Testdatenbank-Sperre geprüft. 1.650 generierte Attributprofile stimmen vollständig mit der vorherigen Berechnung überein. Für 2.1.0 wurden 1.900 Jugendkader mit 45.600 Spielern in allen 19 Profiligen generiert und nach Alter, Position, Nachwuchsqualität, Stärke, Potenzial und Marktwert ausgewertet. 243 Ausnahmetalente und 3.819 große Talente. Drei von 20.472 Spielern im Alter von 15 oder 16 Jahren erreichten Stärke 60. Auf MySQL 8.0.44 wurden Kaderanalyse, gezielte Neugenerierung, Wiederholung, Schutz vorhandener Import- und Vereinsdaten, Änderungen nach der Vorschau und die Testlaufsperre geprüft. Edge prüfte die Jugendanalyse und die individuelle Spielervorschau bei 390 Pixeln. 494 synthetische Profis waren bei identischen Eingaben exakt gleich wie in Version 2.0.4. Frühere Abnahme lokal auf MySQL 8.0.44 mit 25 eingerichteten Ligen aus zwölf Nationen geprüft. Der Volltest mit explizit konfigurierten Staffelgrößen erzeugte 464 Vereine und Stadien, 12.064 Profis, 11.136 Jugendspieler und keine Reserven. Leere, teilbelegte, volle und unbekannte Staffeln, unveränderte Bestandsdaten, bereits volle Ligen bei veralteter Vorschau, Alters- und Positionsprofile, Namen nach Spielernationalität, kalenderfreie Verträge, spätere Ableitung aus der Saisonplanung, Jugendkaderergänzungen, nachträgliche nationale Jugendzuordnung, Jugendspielberechtigung, Wiederaufnahme nach einem Datenbankfehler und wiederholte Freigabe geprüft. Edge prüfte die Ligaauswahl, lesende Vorschau, CSRF, fehlende Speicherleiste, mobile Darstellung und Weiterverarbeitung nach Schließen des Browsers. Für 2.0.2 wurden mit isolierten MySQL-8.0.44-Testdaten der Plan für 18 portugiesische Vereine, belegte Plätze, Vorrang der konfigurierten Sollgröße und die Zielvereine für einen Verein sowie eine oder mehrere Ligen geprüft. Im Edge-Formulartest wurden die Portugal-Eingabe, das gesperrte Feld bei unbekannten oder vollen Ligen, Moduswechsel, Direktlinks und Datenauswahl beim Absenden geprüft.",
    "history": [{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.2.1","to":"2.2.2"},"umfang":{"to":"Direktstart auf der aktuellen Installation mit Schutz vorhandener Fremdkader"}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.2.0","to":"2.2.1"},"umfang":{"to":"Direkter Schnelllauf in der Alle-Ligen-Auswahl des Vereinsgenerators."}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.1.0","to":"2.2.0"},"umfang":{"to":"Wiederaufnehmbarer Testwelt-Schnelllauf mit Massenanlage und unveränderter Spielerberechnung."}}},
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "version": {"from": "2.0.4", "to": "2.1.0"},
          "umfang": {"from": "Gemeinsame Stärkereferenz der Profi- und Jugendkader", "to": "Alters- und Nachwuchsprofile mit individueller Jugendanalyse und geprüftem Austausch markierter Testjugend"}
        }
      },
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "umfang": {
            "from": "Manuelle Vereins- und Spielergenerierung",
            "to": "Testweltaufträge mit gespeicherter Vorschau, synthetischen Profilen und Paketverarbeitung"
          }
        }
      },
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "version": {
            "from": "2.0",
            "to": "2.0.1"
          },
          "umfang": {
            "from": "Mehrstufige Planung mit Datenbankauftrag und vorgegebener Saisondauer",
            "to": "Ligaauswahl mit freien Plätzen, sitzungsgebundene Vorschau, Namenslisten nach Nationalität und kalendarische Vertragsenden"
          }
        }
      },
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "version": {
            "from": "2.0.1",
            "to": "2.0.2"
          },
          "umfang": {
            "from": "Keine Standardgröße für die Liga Portugal und gleichzeitige Anzeige der Vereins- und Ligaauswahl",
            "to": "18 Vereine als Standard für die Liga Portugal und ein sichtbares Auswahlfeld je Generierungsumfang"
          }
        }
      },
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "version": {
            "from": "2.0.2",
            "to": "2.0.3"
          },
          "umfang": {
            "from": "Die Ligagröße begrenzt die Eingabe für eine einzelne Liga",
            "to": "Die eingegebene Anzahl bestimmt die neuen Vereine in einer einzelnen Liga. Das automatische Auffüllen verwendet weiterhin die bekannten Sollgrößen. Aktive Vereine ohne Profis können einen vollständigen Profikader erhalten."
          },
          "tests": {
            "from": "Vorschau mit Standardgröße für Portugal",
            "to": "Isoliertes MySQL 8.0.44 und Edge. Direkte Anzahl in unbekannter und voller Liga, Bestandsvereine, Fortsetzung ohne Sollgröße, gleichnamiger Verein und automatischer Auffüllmodus geprüft. Die Profikader-Vorschau berücksichtigt ausschließlich aktive Vereine ohne vorhandene Profis."
          }
        }
      },
      {
        "at": "2026-12-12",
        "actor": "Codex",
        "changes": {
          "version": {"from": "2.0.3", "to": "2.0.4"},
          "umfang": {
            "from": "Getrennte Vereinsnamensgenerierung und generische Schätzbereiche für schwächere Ligen",
            "to": "Gemeinsame Länderlisten und Dublettenprüfung für beide Vereinsgeneratoren, gültige österreichische Spielernamenslisten, automatische Standard-Altersprofile und nach Land sowie Ligastufe kalibrierte synthetische Stärke und Marktwerte."
          },
          "tests": {
            "from": "Lokale Abnahme der freien Vereinsanzahl",
            "to": "Klassische Anlage von zweimal zehn Vereinen zusätzlich zum Bestand in isoliertem MySQL 8.0.44 geprüft. 3.840 generierte Profile aus Österreich und Deutschland auf länderpassende Namen, Altersgrenzen, Kaderprofile, Stärke- und Marktwertabstufung geprüft. Bestehende Browserregression erfolgreich."
          }
        }
      }
    ]
  },
  "spielerentwicklung": {
    "title": "Spielerentwicklung 3.0",
    "category": "Kader & Spielerentwicklung",
    "description": "Profis, Reserve und Jugend sammeln Fortschritt aus Wettkampfeinsätzen, Leistungen und dem realen Alter. Freundschaftsspiele tragen begrenzt bei. Dauerhafte Attribut- und Stärkeänderungen werden zur Winterpause und am Saisonende übernommen. Spielerprofile zeigen den veröffentlichten Entwicklungsverlauf.",
    "status": "testing",
    "version": "3.0.1",
    "position": 65,
    "public": true,
    "updated": "2026-12-11",
    "priority": "normal",
    "next": "Ausgangswerte abnehmen, Migration 202612110009 anwenden und die Entwicklung im AdminCenter freigeben. Anschließend den normalen Saisonbetrieb auf STRATO abnehmen.",
    "tests": "Die lokale Modellsimulation verwendet 10.000 Profile auf Basis von 277 Exportprofilen aus neun Vereinen über 1.080 reale Kalendertage. Die mittlere Stärke stieg nach zwölf RMD-Saisons um 0,99 Punkte. 120 Profile wurden über 1.800 Kalendertage verfolgt. Zwei lokale MySQL-8.0.44-Testzyklen mit 206 Profilen je Phase haben 824 Entwicklungsbuchungen veröffentlicht.",
    "history": [{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.1.1","to":"2.1.2"},"umfang":{"from":"Teilweise saisonbezogene Altersfortschreibung","to":"Geburtsdatumsbasierte Altersberechnung für Profis und Jugendspieler"}}},{"at":"2026-12-10","actor":"Projektstand","changes":{"version":{"from":"2.1.2","to":"3.0"},"umfang":{"from":"Entwicklungspunkte wurden beim jeweiligen Spiel verarbeitet","to":"Pflichtspieldaten sammeln sich bis zur Wochenprüfung. Position, Leistung, Spielpraxis und Alter steuern einzelne Fähigkeiten. Saisonverlauf und Kader zeigen belegte Veränderungen ab der ersten Erfassung."}}},{"at":"2026-12-10","actor":"Projektstand","changes":{"umfang":{"from":"Dauerhafte Attributänderungen bei der Wochenprüfung","to":"Zwei offizielle Updates je Spielwelt-Saison. Der Fortschritt wird fortlaufend erfasst. Grenzen je Update, Saison und zwölf reale Monate wirken getrennt für Zuwachs und Rückgang."}}},{"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"3.0","to":"3.0.1"},"umfang":{"from":"Saisonupdates und Wartungsfenster","to":"Dezimale Entwicklungsbuchungen, administrativer Entwicklungsstart, Entwicklungsmonitor und geprüfter Wiederanlauf"}}}]
  },
  "scouting": {
    "title": "Scouting & Nachwuchs",
    "category": "Kader & Spielerentwicklung",
    "description": "Scoutingaufträge, Berichte und Nachwuchsrekrutierung sind Teil der Kaderplanung.",
    "status": "integrated",
    "version": "",
    "position": 70,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Internationales Scoutingnetz und Entwicklungspfade von der Jugend bis zu den Profis weiter ausbauen.",
    "tests": "YouthScoutingModel, YouthScoutingMissionService und Scouting-Berichtsarchiv vorhanden."
  },
  "vereinsfinanzen": {
    "title": "Vereinsfinanzen & Sponsoring",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Finanzzentrale, Buchungen, Saisonfinanzen, Kredite und Sponsorenverträge sind Teil des Vereinsmanagements.",
    "status": "integrated",
    "version": "2.0",
    "position": 80,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Saisonübergreifende Prognosen und Wechselwirkungen mit Personal, Stadion und Transfers prüfen.",
    "tests": "FinancesModel, FinanceSeasonSettlementService, Sponsorenaktionen und Finanzzentralen-Migration vorhanden."
  },
  "vereinsboerse": {
    "title": "Vereinsbörse 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Interaktive Kursverläufe, Aktionärsstruktur, Kapitalmaßnahmen mit Vorschau, internationaler Börsenmarkt und saisonbezogene Börsenchronik.",
    "status": "testing",
    "version": "2.0.2",
    "position": 82,
    "public": false,
    "updated": "2026-12-04",
    "priority": "high",
    "next": "Balancing mit vollständigen Spielweltsaisons und unterschiedlichen Vereinstypen prüfen. Admin-Zustandsvorschauen und Beobachtungsliste ergänzen. Freigabe auf STRATO steht aus.",
    "tests": "Sechs Ansichten, Filter, öffentliche Börsenprofile und serverseitige Kapitalvorschau in Edge geprüft. MySQL-Prüfungen für Anteilsberechnung, drei Saisonabschlüsse, Wiederholungen, Liquidität, Buchungen und gleichzeitige Bestätigungen. Hotfix D1A7DE4B: Konstruktorsignatur an IModel angepasst. Alle sechs Ansichten und Kapitalmaßnahmen erneut mit den Projekt-Interfaces geprüft. Betrag und Währung in den Kennzahlen bei 320, 390 und 1.600 Pixeln auf einer Zeile geprüft.",
    "history": [{"at":"2026-12-04","actor":"Projektstand","changes":{"status":{"from":null,"to":"testing"},"version":{"from":null,"to":"2.0"}}},{"at":"2026-12-04","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.0.1"}}},
      {"at":"2026-12-04","actor":"Projektstand","changes":{"version":{"from":"2.0.1","to":"2.0.2"}}}
    ]
  },
  "sponsoringzentrale": {
    "title": "Sponsoringzentrale 3.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Vereinspartnerschaften mit Sponsorenpyramide, Unternehmensprofilen, Saisonangeboten, Verhandlungen, Zufriedenheitsanalyse, Saisonhistorie und Verknüpfung mit der Stadionvermarktung. Partnerbindung, Zuschüsse für Familientage, Liga- und Ausrüsterklauseln, geografische Tätigkeitsbereiche sowie ganzjährige Angebote ergänzen die Sponsorenverwaltung.",
    "status": "integrated",
    "version": "3.0",
    "position": 81,
    "public": true,
    "updated": "2026-11-27",
    "priority": "high",
    "next": "Wirtschaftliches Balancing nach Vereinsgröße über mehrere Spielweltsaisons, Abnahme auf STRATO. Zusätzliche Vermarktungsflächen später bewerten. Geografische Bereiche, Ausrüsterklauseln und Zuschussbuchungen über mehrere Saisons abnehmen. Produktivabnahme offen.",
    "tests": "Migration 202611260008 auf lokaler SQL-Testinstanz angewendet und erneut aufgerufen. Sieben Ansichten in Edge bei 1440 und 390 Pixeln geprüft. Angebotsfilter, Unternehmensprofil, Gegenangebot, Vertragsannahme und AdminCenter aufgerufen. Saisonvorbereitung, deaktivierter Sponsor, Branchenkonflikt, saisonbezogene Buchung, vorgemerkte Verlängerung, wiederholte Auszahlung, automatischer Abschluss mit Freigabegrenzen und einmalige Kündigungsstrafe in Testfällen geprüft.",
    "history": [
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":null,"to":"revision"}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"title":{"from":"Sponsoringzentrale 2.0","to":"Sponsoringzentrale 3.0"},"status":{"from":"integrated","to":"revision"},"version":{"from":"2.0","to":"3.0"},"description":{"from":"Vereinspartnerschaften mit Sponsorenpyramide, Unternehmensprofilen, Saisonangeboten, Verhandlungen, Zufriedenheitsanalyse, Saisonhistorie und Verknüpfung mit der Stadionvermarktung.","to":"Vereinspartnerschaften mit Sponsorenpyramide, Unternehmensprofilen, Saisonangeboten, Verhandlungen, Zufriedenheitsanalyse, Saisonhistorie und Verknüpfung mit der Stadionvermarktung. Partnerbindung, Zuschüsse für Familientage, Liga- und Ausrüsterklauseln, geografische Tätigkeitsbereiche sowie ganzjährige Angebote ergänzen die Sponsorenverwaltung."},"next":{"from":"Wirtschaftliches Balancing nach Vereinsgröße über mehrere Spielweltsaisons, Abnahme auf STRATO. Zusätzliche Vermarktungsflächen später bewerten.","to":"Wirtschaftliches Balancing nach Vereinsgröße über mehrere Spielweltsaisons, Abnahme auf STRATO. Zusätzliche Vermarktungsflächen später bewerten. Geografische Bereiche, Ausrüsterklauseln und Zuschussbuchungen über mehrere Saisons abnehmen. Produktivabnahme offen."}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"}}}
    ]
  },
  "rmd-stadium-economy": {
    "title": "RMD Stadium Economy & Attendance 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Ligaprofile für Nachfrage und Preisreferenzen, gemeinsame Stadionprognose und Ticketabrechnung, Zuschauerrekorde und automatische Ligabewertung.",
    "status": "testing",
    "version": "2.0",
    "position": 95,
    "public": false,
    "updated": "2026-12-12",
    "priority": "high",
    "next": "Vollständigen integrierten Fünf-Saisons-Lauf, langfristige Auswirkungen auf Vereinsbudgets und STRATO-Abnahme durchführen. Zuschauerrekorde im allgemeinen Rekordsystem in der produktionsnahen Spielwelt und weiterführende Medienereignisse prüfen.",
    "tests": "Isoliertes MySQL 8.0.44 mit Installationsschema. 28 Ligaprofile samt Aliasen, erneuter Migrationsaufruf nach manueller Preisanpassung, Kapazitätsgrenzen, Preisreaktion, Stadionausbau, Dauerkarten, historische Zuschauerzahlen und reguläre Ticketbuchung mit Wiederanlauf geprüft. Die produktive Bewertungslogik lief mit vorbereiteten Ergebnissen über 1, 3, 5, 10 und 20 Saisonzyklen. Zuschauerrekorde werden in der vorhandenen Rekordansicht aus abgeschlossenen Spielen und gespeicherten Buchungs- und Kapazitätsdaten berechnet. Historische Kapazität und Einnahmen, Club- und Wettbewerbsbezug und der Ausschluss nicht freigegebener Ligen wurden auf MySQL 8.0.44 geprüft.",
    "history": [{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":null,"to":"Stadionnachfrage, Ligaeinstellungen, Auswertungen und Bewertungen im regulären Saisonabschluss"}}}]
  },
  "stadion": {
    "title": "Stadionzentrale 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Stadionbereiche, Ausbau, Stadionverträge und Zuschauerkapazität lassen sich verwalten.",
    "status": "integrated",
    "version": "2.0",
    "position": 90,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Ausbau, Auslastung und Rückwirkungen auf Eintrittserlöse mit unterschiedlichen Vereinsgrößen testen.",
    "tests": "StadiumCenterDataService, Stadion-Ausbaumodul und Stadionzentralen-Migration vorhanden."
  },
  "ticketzentrale": {
    "title": "Ticketzentrale 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Eintrittspreise, Zuschauerzahlen und Einnahmen lassen sich in der Ticketzentrale auswerten.",
    "status": "revision",
    "version": "2.0",
    "position": 100,
    "public": true,
    "updated": "2026-11-26",
    "priority": "high",
    "next": "Preisgestaltung und Einnahmenprognosen mit Dauerkarten und wechselnder Nachfrage prüfen.",
    "tests": "TicketPricingService, TicketingDashboardService und Ticketzentrale-Migration sind integriert. Wirtschaftliche Abnahme offen."
  },
  "dauerkarten": {
    "title": "Dauerkarten (Ticketzentrale 2.1)",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Die Ticketzentrale enthält Dauerkarten, die Dauerkartenbörse und einen Kalkulator. Planung, Verkäufe und Abrechnungen folgen dem Ligaspielplan.",
    "status": "integrated",
    "version": "2.1.1",
    "position": 105,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Migration 202611260002 und Zuordnung der Liga zur Spielweltsaison auf STRATO prüfen. Nachfrage und Abrechnung über mehrere Saisons mit unterschiedlichen Vereinsgrößen abnehmen.",
    "tests": "Reiter und Kalkulator werden auch bei ausstehender Saison oder Migration angezeigt. Die Saisonverwaltung verwendet die vorhandenen Spielplandaten.",
    "history": [{"at":"2026-11-26","actor":"Projektstand","changes":{"description":{"from":"Dauerkarten und deren Saisonbezug sind in der Ticketzentrale verankert.","to":"Die Ticketzentrale enthält Dauerkarten, die Dauerkartenbörse und einen Kalkulator. Planung, Verkäufe und Abrechnungen folgen dem Ligaspielplan."}}}]
  },
  "transfermarkt": {
    "title": "Transfermarkt",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Transfers, Angebote und Vertragsverhandlungen gehören zur Kaderplanung.",
    "status": "integrated",
    "version": "",
    "position": 110,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Saisonwechsel, offene Angebote und Vereinsbudgets in kombinierten Tests abdecken. Jugend-Stammdatenkorrektur mit Bayern und Manchester United sowie fehlenden Transfermarkt-Zuordnungen auf STRATO abnehmen.",
    "tests": "Transferaktionen und Vertragslogik im Quellcode vorhanden. Geburtsdatumsformate lokal geprüft. Geschützte Vorschau und Bestätigung für fehlende Jugendgeburtsdaten ergänzt. Reale Quellen- und Bestandsprüfung offen.",
    "history":[{"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Jugendimport mit Geburtsdaten aus der Kaderzeile","to":"Geburtsdatum auch aus verifiziertem Spielerprofil und begrenzte Bestandskorrektur mit Vorschau"}}}]
  },
  "negotiation-center": {
    "title": "RMD – Contract Experience 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Transferzentrale und fmPad nutzen dieselben Verhandlungsräume und Serveraktionen. Der Arbeitsbereich verbindet Spielerakte, echte Rückmeldungen, das Angebotsformular, dynamische Dokumente, Finanzvorschau und Gesprächsverlauf. Die Spielervertragslogik prüft auch nach einer Vereinseinigung die angebotenen Konditionen.",
    "status": "revision",
    "version": "4.0.0",
    "position": 111,
    "public": false,
    "updated": "2026-12-06",
    "priority": "high",
    "next": "Vollständigen Ablauf mit zwei realen Managerkonten auf STRATO-TestWS abnehmen und Benachrichtigungen im echten Postfach prüfen. Rückabwicklung, Medienprojektionen sowie Buchungen über einen Saisonwechsel separat auf TestWS abnehmen. Vertragsverlängerungen nutzen einen eigenen Ablauf. Handgeld, getrennt konfigurierbare Sofortzahlungen und strukturierte KI-Spielergegenangebote erfordern zusätzliche Geschäftslogik.",
    "tests": "Lokale PHP- und JavaScript-Prüfung sowie Twig-Rendering für laufende, neue und archivierte Verhandlungen. MySQL 8.0.44 prüft alte Angebotsstände, Versionskonflikte, Annahme bei zwei menschlichen Managern, KI-Ablehnung, Nachrichten- und Benachrichtigungs-Deduplizierung, Archivzugriff, Abschlussfreigabe, Raten und Leihkauf einschließlich Rollback. Lokale Edge-Prüfungen im fmPad von 320 bis 1.440 Pixeln sowie am Desktop von 390 bis 1.440 Pixeln. Geprüft wurden unter anderem Live-Beträge in der Vorschau, Dokumentsuche über Versionsanker, Vertragsfelder, Entwurfswiederherstellung und Pflichtbestätigung. Keine neue Migration.",
    "history": [
      {
        "at": "2026-12-05",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "revision"
          },
          "umfang": {
            "from": "Version 2.0 mit zweistufiger Verhandlung",
            "to": "Neue Transferzentrale, Verhandlungsraum, Angebots- und Vertragsversionen, Archiv, Live-Chat, private Entwürfe, finanzielle Vorschau und Anbindung an fmPad und AdminCenter. Teilabnahme lokal."
          }
        }
      },
      {
        "at": "2026-12-05",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "3.0",
            "to": "3.0.1"
          },
          "umfang": {
            "from": "Statisches Vereinsbüro und Ratenvorschau",
            "to": "Character Studio, ereignisgesteuerte 2,5D-Szenen, saisonübergreifende Transferplanung, korrigierte Restbeträge und aufgeschobener Vertragsbeginn bei Kaufpflicht."
          }
        }
      },
      {
        "at": "2026-12-05",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "3.0.1",
            "to": "3.0.2"
          },
          "layout": {
            "from": "Breiter Bildkopf und dreispaltiger Editor",
            "to": "Kompakter Verhandlungsraum im Stadium-Design mit Chat, fünf Phasen, Angebotsvergleich, Live-Vorschau und Transferverhandlungen auf der fmPad-Startseite."
          }
        }
      },
      {
        "at": "2026-12-05",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "3.0.2",
            "to": "3.0.3"
          },
          "umfang": {
            "from": "Startkarte und Verweis auf den Verhandlungsraum",
            "to": "Tablet-Transfer-App mit gemeinsamen Serveraktionen, Verlaufspaginierung, Archiv, Angebotsvorlagen, Beobachtungsliste und fmMail-Anbindung."
          }
        }
      },
      {
        "at": "2026-12-06",
        "actor": "Projektstand",
        "changes": {
          "version": {
            "from": "3.0.3",
            "to": "4.0.0"
          },
          "layout": {
            "from": "Charakter-Szenen, Animationen und Kamerawahl",
            "to": "Verworfen und durch Spielerakte, Vertragsarbeitsbereich und versionsbezogenen Gesprächsverlauf ersetzt."
          }
        }
      },
      {
        "at": "2026-12-06",
        "actor": "Projektstand",
        "changes": {
          "Spielerzustimmung": {
            "from": "Automatische Annahme eines gültigen Angebots zwischen zwei menschlichen Managern",
            "to": "Spieler bewerten die Vertragskonditionen auch bei zwei menschlichen Managern. Die zusätzliche Wechselbereitschaftsprüfung bleibt auf KI-Konstellationen beschränkt."
          }
        }
      }
    ]
  },
  "transfer-signing-day": {
    "title": "RMD – Signing Day & Transfer Experience 2.0",
    "category": "Finanzen & Vereinsmanagement",
    "status": "revision",
    "version": "2.0",
    "public": false,
    "updated": "2026-12-06",
    "priority": "high",
    "position": 112,
    "description": "Abschlussprüfung mit versionsbezogenen Bestätigungen, archivierter Signing Day und eigene Präsentationen für Neuzugang und Abgang. Die Transfer-App im fmPad verwendet dieselben Daten. Bestehende Medienereignisse und Social Feed erhalten offizielle Meldungen, Vertragsdetails bleiben beim berechtigten Verein.",
    "tests": "MySQL 8.0.44: Vertragsangebot nach Vereinseinigung mit Ablehnung und Annahme, veraltete Fassungen, direkter Transfer, Raten und Leihoption, Rückabwicklung bei erzwungenem Buchungsfehler, historischer Schnappschuss, wiederholte Transferwirkung, gezielte Gegenbuchung von Sponsorenbonus und Fanänderung, Social-Feed-Deduplizierung für beide Vereine und vertraulicher Spielervertrag. Edge: Signing Day, Abschlussprüfung und beide Präsentationen von 320 bis 1.440 Pixeln mit Desktop- und fmPad-Layout. Keine neue Migration.",
    "next": "Abnahme auf STRATO-TestWS mit realen Managerkonten und Transferkomitee. Terminierte Festtransfers, Saisonwechsel der Transferwirkung, tatsächlicher spielerbezogener Zusatzabsatz, Medien-/fmTV-Spotlight und lückenlose Zuordnung älterer Bestätigungen offen. Besonderheiten von bestehenden Kaufpflichten und Rückabwicklung mit historischen Effekten gesondert prüfen.",
    "history": [
      {
        "at": "2026-12-06",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "revision"
          },
          "umfang": {
            "from": "Alte Spielerpräsentation",
            "to": "Signing Day, bestätigte Dokumente, Abschied und Neuzugang, Archiv, fmPad und offizieller Social Feed."
          }
        }
      }
    ]
  },
  "fanshop": {
    "title": "Fanshop & Merchandising 3.0",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Merchandisingzentrale mit 27 Standardprodukten, Produktionsplanung, Kollektionen, Spielervermarktung, vier Vertriebskanälen und saisonbezogener Abrechnung. Standardmotive greifen die Vereinsfarben auf. Manager können eigene Produkt- und Titelbilder hinterlegen. Vorbestellungen mit Verbuchung bei Auslieferung, internationaler Vertrieb, getrennte Restbestände früherer Trikotauflagen, saisonale Aktionen, personalisierte Artikel, limitierte Editionen und Produktionsfreigaben erweitern das Angebot.",
    "status": "integrated",
    "version": "3.0",
    "position": 115,
    "public": true,
    "updated": "2026-11-27",
    "priority": "normal",
    "next": "Balancing über mehrere Spielweltsaisons und Abnahme auf STRATO. Weitere Ereignisquellen automatisch anbinden. Fehlende Ereignisse können anhand einer Quelle im AdminCenter bestätigt werden. Historische Einzelverkäufe vor Einführung des Verkaufsjournals sind nicht rekonstruiert. Personalisierte Produkte nach Spielerwechsel sowie weitere Delegationsabläufe in einer Mehrsaison-Abnahme prüfen. Trikotabverkauf, saisonale Aktionen und limitierte Auflagen über mehrere Saisons abnehmen.",
    "tests": "Migration und Katalog mit 27 Produkten, elf Kollektionen und neun Editionsvorlagen geprüft. Acht Ansichten bei 1440 und 390 Pixeln, manuelle Produktion und Auftrag im AdminCenter geprüft. Testfälle für Lagerzugang, drei Vertriebskanäle, Wareneinsatz, Einmalbuchung, Saisonlimit, Kollektion und Meisteredition einschließlich Abverkauf nach Ablauf bestanden. In 2.0.1 zusätzlich Bayern-Wappen als Farbquelle, Titelbild und Vereinspfad im Browser, Upload, vereinsgebundener Zugriff, Rücksetzen und differenzierte Popularität ohne Saisonstatistik geprüft.",
    "history": [
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":"integrated","to":"revision"},"version":{"from":"","to":"2.0"}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.0.1"},"description":{"from":"Standardmotive und Spielervermarktung","to":"Vereinsfarben für Standardmotive, vereinseigene Produkt- und Titelbilder sowie nachvollziehbare Fanpopularität"}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"title":{"from":"Fanshop & Merchandising 2.0","to":"Fanshop & Merchandising 3.0"},"status":{"from":"integrated","to":"revision"},"version":{"from":"2.0.1","to":"3.0"},"description":{"from":"Merchandisingzentrale mit 27 Standardprodukten, Produktionsplanung, Kollektionen, Spielervermarktung, vier Vertriebskanälen und saisonbezogener Abrechnung. Standardmotive greifen die Vereinsfarben auf. Manager können eigene Produkt- und Titelbilder hinterlegen.","to":"Merchandisingzentrale mit 27 Standardprodukten, Produktionsplanung, Kollektionen, Spielervermarktung, vier Vertriebskanälen und saisonbezogener Abrechnung. Standardmotive greifen die Vereinsfarben auf. Manager können eigene Produkt- und Titelbilder hinterlegen. Vorbestellungen mit Verbuchung bei Auslieferung, internationaler Vertrieb, getrennte Restbestände früherer Trikotauflagen, saisonale Aktionen, personalisierte Artikel, limitierte Editionen und Produktionsfreigaben erweitern das Angebot."},"next":{"from":"Balancing über mehrere Spielweltsaisons und Abnahme auf STRATO. Weitere Ereignisquellen automatisch anbinden. Fehlende Ereignisse können anhand einer Quelle im AdminCenter bestätigt werden. Historische Einzelverkäufe vor Einführung des Verkaufsjournals sind nicht rekonstruiert.","to":"Balancing über mehrere Spielweltsaisons und Abnahme auf STRATO. Weitere Ereignisquellen automatisch anbinden. Fehlende Ereignisse können anhand einer Quelle im AdminCenter bestätigt werden. Historische Einzelverkäufe vor Einführung des Verkaufsjournals sind nicht rekonstruiert. Personalisierte Produkte nach Spielerwechsel sowie weitere Delegationsabläufe in einer Mehrsaison-Abnahme prüfen. Trikotabverkauf, saisonale Aktionen und limitierte Auflagen über mehrere Saisons abnehmen."}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"}}}
    ]
  },
  "vereinsgelaende": {
    "title": "Vereinsgelände 3.0",
    "category": "Infrastruktur",
    "description": "Gebäude und Ausbaustufen entwickeln das Vereinsgelände weiter. Die Darstellung und wirtschaftlichen Effekte werden weiter überarbeitet.",
    "status": "revision",
    "version": "3.0",
    "position": 120,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Gelände-Editor, Referenzbildverarbeitung, Ausbau und Gebäudeeffekte gemeinsam abnehmen.",
    "tests": "Die zwölf gemeldeten Einrichtungen verwenden passende Fotomotive. Zuordnung für Stufen 0 bis 5 und bestehende individuelle Motive lokal geprüft. Elf Karten und die Bauvorschau in Edge geprüft. VIP-Lounge über die Bildzuordnung geprüft. Durchgängiger Test aller Gebäudeeffekte und Sichtprüfung auf STRATO offen."
  },
  "manageralltag": {
    "title": "Dashboard, Managerbüro & fmPad",
    "category": "Manageralltag",
    "description": "Dashboard, Managerbüro, fmPad und FMscore bündeln Nachrichten, Aufgaben und Ergebnisse. Im Managerbüro stehen Nachrichten und Manager-Agenda direkt unter den Spieltickets. Sechs Vereinskennzahlen, die nächsten sieben Tage und ein Tätigkeitsbericht ergänzen die Übersicht.",
    "status": "integrated",
    "version": "2.1",
    "position": 130,
    "public": true,
    "updated": "2026-12-03",
    "priority": "normal",
    "next": "Sicht- und Funktionsabnahme auf STRATO. Navigationswege und Berechtigungen für Manager mit verschiedenen Vereinsrollen prüfen. Weitere Ereignisse und Vorschläge anbinden.",
    "tests": "HomeDashboardModel, fmpad.php und fmPad-AdminCenter mit FMscore vorhanden. Managerbüro lokal in Edge bei 1700, 1366, 900 und 390 Pixeln geprüft. Kartenreihenfolge, gleich hohe Tickets mit und ohne Spiel, Mannschaftstabs, Analyse, Statistik und Highlights, sechs Kennzahlen, Postfach- und Agendaeinstieg, Trainingsplan und Baufortschritt mit gespeicherten QA-Daten geprüft. Spielresultat und Finanzbuchung im Tätigkeitsbericht sowie stabiler Besuchszeitpunkt bei Neuladen und JSON-Aktualisierung geprüft. fmPad 2.1: 20 neue Startbildschirm-Kacheln in Edge bei 320, 390, 900 und 1.440 Pixeln geprüft, einschließlich echter Anzeigewerte aus der Testantwort für fmMail, Mitteilungen und fmTV, zweiter App-Seite, eigenem Icon und Aufruf der News.",
    "history": [
      {"at":"2026-11-27","actor":"Projektstand","changes":{"description":{"from":"Dashboard, Managerbüro, fmPad und FMscore bündeln Nachrichten, Aufgaben und Ergebnisse. Der Kalender hilft bei der Terminplanung.","to":"Dashboard, Managerbüro, fmPad und FMscore bündeln Nachrichten, Aufgaben und Ergebnisse. Der Kalender hilft bei der Terminplanung. Das bestehende Büro zeigt Handlungsbedarf, Freigaben, Vereinskennzahlen und seit der vorherigen Anmeldung erfasste Vorgänge."},"next":{"from":"Navigationswege und Berechtigungen für Manager mit verschiedenen Vereinsrollen prüfen.","to":"Navigationswege und Berechtigungen für Manager mit verschiedenen Vereinsrollen prüfen. Weitere Ereignisse und Vorschläge anbinden. Produktivabnahme steht aus."}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"description":{"from":"Dashboard, Managerbüro, fmPad und FMscore bündeln Nachrichten, Aufgaben und Ergebnisse. Der Kalender hilft bei der Terminplanung. Das bestehende Büro zeigt Handlungsbedarf, Freigaben, Vereinskennzahlen und seit der vorherigen Anmeldung erfasste Vorgänge.","to":"Dashboard, Managerbüro, fmPad und FMscore bündeln Nachrichten, Aufgaben und Ergebnisse. Im Managerbüro stehen Nachrichten und Manager-Agenda direkt unter den Spieltickets. Sechs Vereinskennzahlen, die nächsten sieben Tage und ein Tätigkeitsbericht ergänzen die Übersicht."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"","to":"2.1"},"umfang":{"from":"Standard-App-Symbole im fmPad","to":"20 Startbildschirm-Kacheln nach der Projektvorlage mit dynamischen Zählern und weiter nutzbaren Admin-Icons."}}}
    ]
  },
  "rmd-dashboard-3": {
    "title": "Dashboard 3.0 – Royal Matchday Experience",
    "category": "Manageralltag",
    "description": "Dreispaltige Startseite mit Wochenkalender, Titelnews und FMscore über die Breite der Mittelspalte mit den Tabs Live, Heute und Morgen. Heute hat die Untertabs Anstehend und Ergebnisse für Begegnungen mit heutigem Spieldatum. Die Ansichten mit Einträgen wechseln alle 15 Sekunden und lassen sich manuell auswählen oder pausieren. Live-Links öffnen die reguläre Spielseite; alte livematch-Links werden dorthin weitergeleitet. Das gemeinsame Frontend lädt die Stadium- und Navigationsstile einmalig im Dokumentkopf. Eine abschließende Schutzschicht hält auch ältere Modulseiten, Fehlerseiten und lokale Bootstrap-Kompatibilität im einheitlichen Stadium-Design. News aus der Spielwelt und Community-Chat beginnen darunter auf gleicher Höhe. Widget-Einstellungen werden pro Manager gespeichert. Der Vereinswert nutzt die Berechnung des Managerbüros. Header-Suche, Social Feed, Forum, Community-Statistik und Footer sind eingebunden.",
    "status": "integrated",
    "version": "3.0.9",
    "position": 131,
    "public": false,
    "updated": "2026-12-02",
    "priority": "high",
    "next": "Auf STRATO deployen, Migration 202611280007 und Template-Cache prüfen. Neues Headerlogo auf den gerenderten Seiten prüfen. Favicon hinterlegen. Suche, Antwortzeiten, Rollen, News, echte Live-Spiele, vollständige Modulroute, Social-Assets, Kalender und Regressionen für die betroffenen Spielmodule auf dem Zielsystem abnehmen.",
    "tests": "PHP-/JS-Syntax und MySQL 8.0 geprüft. Edge lokal bei 1700, 1366, 900 und 390 Pixeln: Stadium-Layout, keine Ligatabelle oder Reserve-/Jugend-Kacheln, Suche mit Umlautalternative und Tastatur, Widget-Persistenz und Rücksetzen. Chat mit lokaler Historie: neueste und ältere Beiträge, stabile Leseposition, Hinweis, Kanalwechsel, Senden. Identischer Vereinswert im Managerbüro und auf der Startseite. 401/403 für geschützte Endpunkte lokal geprüft. Forum-Tabs, inkrementelle FMscore-Antwort, mobile Suche und öffentliche Startseite lokal geprüft. Die Aufstellung konnte in der QA-Kopie wegen des fehlenden vorhandenen Felds form_rating nicht abgenommen werden. In 3.0.1 fünf von sechs Begegnungen aus MySQL im FMscore, Spielverlinkung, Kartenanordnung bei 1700, 1366, 900 und 390 Pixeln sowie Ausblenden von Chat und FMscore geprüft. In 3.0.2 vorhandenes Headerlogo geladen und Vereinsname, Platzierung und lange Eurobeträge bei 1700, 1366, 900 und 390 Pixeln in Edge geprüft. In 3.0.3 auf MySQL 8.0 und Edge laufende, beendete, verspätete und zukünftige Begegnungen, Sortierung, inkrementelle Antwort, automatischen Wechsel nach 15 Sekunden, manuelle Auswahl und Pause geprüft. Der Live-Link öffnete die Stadium-Spielseite. Widget bei 320, 390, 900 und 1700 Pixel geprüft. In 3.0.4 Tages-Tabs und die einmalige Einbindung der gemeinsamen Stile auf neun Frontend-Routen lokal geprüft. In 3.0.5 Untertabs, Ausschluss gestriger Ergebnisse, Tageswechselgrenzen, Rotation, Leermeldung und vier Bildschirmbreiten in Edge und MySQL 8.0 geprüft. In 3.0.6 PHP-Lint, lokale Stilquellen, Weiterleitung eines alten livematch-Links sowie die moderne 404-Fehlerseite bei 320, 390, 430, 768 und 1440 Pixeln in Edge geprüft. In 3.0.7 die wiederhergestellte Wochenansicht mit sieben nebeneinanderstehenden Kalendertagen lokal in Edge bei 1.440 Pixeln geprüft.",
    "history": [
      {"at":"2026-11-28","actor":"Projektstand","changes":{"status":{"from":null,"to":"integrated"},"version":{"from":null,"to":"3.0"}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"version":{"from":"3.0","to":"3.0.1"},"layout":{"from":"FMscore neben dem Chat, News unter FMscore; bis zu vier Begegnungen","to":"FMscore über die gesamte Mittelspalte; bis zu fünf Begegnungen. News und Chat beginnen darunter auf gleicher Höhe."}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"version":{"from":"3.0.1","to":"3.0.2"},"darstellung":{"from":"Vereinskarte durch altes Raster eingeschränkt und Textmarke als Logoersatz","to":"Vereinskarte mit voller Inhaltsbreite und bestehendem Logo als Header-Fallback"}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"3.0.2","to":"3.0.3"},"fmscore":{"from":"Live, Heute und Morgen mit Ziel livematch","to":"Anstehende Spiele und letzte Ergebnisse mit 15-Sekunden-Wechsel und regulärer Spielseite für Live-Links"}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"3.0.3","to":"3.0.4"},"fmscore":{"from":"Anstehende Spiele und letzte Ergebnisse","to":"Live, Heute mit jüngsten Ergebnissen und Morgen"},"layout":{"from":"Mehrfache und späte Einbindung gemeinsamer Designregeln","to":"Einmalige, geordnete Einbindung im Dokumentkopf"}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"3.0.4","to":"3.0.5"},"fmscore":{"from":"Heute mit gemischter Liste und Ergebnissen früherer Tage","to":"Untertabs Anstehend und Ergebnisse unter Heute für Begegnungen mit heutigem Spieldatum"}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"3.0.5","to":"3.0.6"},"darstellung":{"from":"Modul- und Fehlerseiten konnten spätere externe oder ältere Styles übernehmen","to":"Lokale Bootstrap-Kompatibilität, letzte Stadium-Schutzschicht und moderne Statusseite; alte livematch-Links werden auf die reguläre Spielseite geführt"}}},
      {"at":"2026-11-29","actor":"Hotfix","changes":{"version":{"from":"3.0.6","to":"3.0.7"},"startseite":{"from":"Globale Schutzbereinigung hatte das Home-Grid-Stylesheet ausgehängt","to":"Home-Grid wieder geladen, mit eigener Versionskennung für sichere Cache-Aktualisierung"}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"3.0.7","to":"3.0.8"},"headerlogo":{"from":"Altes Konzept-FM-Logo mit Farbfilter","to":"Offizielles Royal-Matchday-Logo im gemeinsamen Spiel-Header. Logo und Farben in lokal gerenderten Header-Ausschnitten in Edge bei 320, 390, 768 und 1440 Pixeln geprüft."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"3.0.8","to":"3.0.9"},"headerlogo":{"from":"Bereits kompilierte Produktionsvorlagen konnten das alte Bild behalten","to":"Eigener Twig-Cache-Schlüssel für Layout und Navigation, mit offizieller Bilddatei im Update."}}}
    ]
  },
  "rmd-spotlight": {
    "title": "RMD Spotlight & AdminCenter-Verwaltung",
    "category": "Manageralltag",
    "description": "Spotlight-Ankündigungen und automatisch abgeleitete fmTV-, FMscore-, Saison-, Zeitfenster- und RMD-News-Meldungen. Redaktionelles Erstellen, Verknüpfen, Planen, Duplizieren, Pausieren und Archivieren im AdminCenter mit Audit. Zielgruppenfilter, priorisierte Rotation und Ausblenden pro Manager. Redaktionelle Verknüpfungen zu Admin-News und öffentlichen Startseitenbeiträgen. Direkte Startseitenlinks und externe HTTP-/HTTPS-Ziele sowie ein bearbeitbarer Starttermin mit Wochentag.",
    "status": "integrated",
    "version": "1.0.2",
    "position": 132,
    "public": false,
    "updated": "2026-11-29",
    "priority": "high",
    "next": "Upload, Zielgruppen und Statuswechsel mit den produktiven Ereignissen auf STRATO prüfen. Mehrspielwelt-Zielgruppen setzen eine gemeinsame Spielwelt-ID in der Anwendung voraus. Nach der Bereitstellung den AdminCenter-Cache neu aufbauen und Artikelaufrufe, externe Links und Startzeit auf STRATO abnehmen.",
    "tests": "Neue Migration wiederholt auf MySQL 8.0 ausgeführt. Erstellung, Anzeige einer dringenden Meldung, Duplizieren, Pausieren und Ablehnung einer unberechtigten Admin-Rolle lokal im Browser geprüft. Gültiges PNG wurde in WebP umgewandelt, eine Textdatei abgewiesen. Zeitfenster, Priorisierung, Vereinszielgruppe, Anheften und revisionsabhängiges Ausblenden mit lokalen Datensätzen geprüft. In 1.0.1 Formulargruppen bei 1450, 900 und 390 Pixeln, nativer Kalender in Edge und Speichern aller drei Termine geprüft. In 1.0.2 auf lokalem MySQL 8.0 und Edge Admin-News, publizierte Entwicklungsbeiträge, Ausschluss entfallener Quellen sowie von Entwürfen und zukünftigen Beiträgen, Zeitvorgabe und Speicherung, Startseitenadresse und externe Links im Manager-Dashboard mit AJAX-Aktualisierung geprüft. Zielformate serverseitig geprüft. Formular bei 320, 390, 768 und 1440 Pixeln ohne Überlauf. STRATO-Abnahme offen.",
    "history": [
      {"at":"2026-11-28","actor":"Projektstand","changes":{"status":{"from":null,"to":"integrated"},"version":{"from":null,"to":"1.0"}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"version":{"from":"1.0","to":"1.0.1"},"editor":{"from":"Ungruppierte Felder mit Datumswahl über das native Symbol","to":"Formulargruppen mit responsivem Raster und Kalenderöffnung per Klick in das Datumsfeld"}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"1.0.1","to":"1.0.2"},"editor":{"from":"Gemischte Artikelquellen, Freigabeliste für externe Domains und leerer Starttermin","to":"Admin-News und öffentliche Startseitenbeiträge, freie HTTP-/HTTPS-Ziele und Starttermin mit Wochentag"}}}
    ]
  },
  "managerkarriere": {
    "title": "Managerkarriere, Personal & Vorstand",
    "category": "Manageralltag",
    "description": "Karrierehistorie, Personalverwaltung und Vorstandserwartungen ergänzen den Manageralltag. Sechs einstellbare Philosophien, gewichtete Saisonziele und eine Schutzfrist nach Übernahme ergänzen die Vorstandsetage.",
    "status": "integrated",
    "version": "",
    "position": 135,
    "public": true,
    "updated": "2026-11-27",
    "priority": "normal",
    "next": "Reputation, langfristige Saisonziele und Vereinswechsel als zusammenhängende Karriere weiterentwickeln. Saisonwechsel der Ziele, neue Vorstandspersonen und geplante Philosophieänderungen im Mehrsaison-Test abnehmen.",
    "tests": "UserCareerDataService, staff-Modul und Adminseite für Vorstandsverwaltung vorhanden.",
    "history": [
      {"at":"2026-11-27","actor":"Projektstand","changes":{"description":{"from":"Karrierehistorie, Personalverwaltung und Vorstandserwartungen ergänzen den Manageralltag.","to":"Karrierehistorie, Personalverwaltung und Vorstandserwartungen ergänzen den Manageralltag. Sechs einstellbare Philosophien, gewichtete Saisonziele und eine Schutzfrist nach Übernahme ergänzen die Vorstandsetage."},"next":{"from":"Reputation, langfristige Saisonziele und Vereinswechsel als zusammenhängende Karriere weiterentwickeln.","to":"Reputation, langfristige Saisonziele und Vereinswechsel als zusammenhängende Karriere weiterentwickeln. Saisonwechsel der Ziele, neue Vorstandspersonen und geplante Philosophieänderungen im Mehrsaison-Test abnehmen."}}}
    ]
  },
  "mitarbeiterzentrale": {
    "title": "Mitarbeiterzentrale 2.2.1",
    "category": "Manageralltag",
    "description": "Sechs Abteilungen, 39 Positionen und sieben Ansichten für den Mitarbeiterstab. Markt, Merkliste, Verträge, delegiertes Training und Regeneration, automatische Eintrittspreise und Empfehlungen zu Wartung, Spielerverträgen, Scouting und Ticketing, bestehende Mitarbeitereffekte und Vorstandsdaten laufen über die Mitarbeiterzentrale. Beschäftigungsstationen und Verlängerungen stehen im Mitarbeiterprofil. Produktions-, Trainings- und Fanaktionsvorschläge können im Büro und in den jeweiligen Fachbereichen entschieden werden.",
    "status": "integrated",
    "version": "2.2.1",
    "position": 136,
    "public": true,
    "updated": "2026-12-22",
    "priority": "high",
    "next": "Zusätzliche automatische Aufgaben für Transferabschlüsse, Live-Eingriffe und Dauerkarten, weitere Gebäudesynergien, KI-Einstellungen und Abwerbung ergänzen. Reiseberichte sind integriert. Ein eigenständiges Modell für Reisekosten und reisebedingte Ermüdung steht aus. Die Fanshop-Synergie berücksichtigt Marketing, Verkaufsstärke, Gebäudestufe und Zustand. Weitere Fachaufgaben an eine gemeinsame Genehmigung und bestätigte Delegation anbinden.",
    "tests": "0.4.20: STRATO-Fehlerreferenz 83D5D7D2 weiterhin offen; aktuelle Serverdiagnose erforderlich. 0.4.19: Automatische Jugendtrainer-Delegation über echte HTTP-Aktion gespeichert; STRATO-Fehlerreferenz ergänzt. Migration auf MySQL wiederholt. Alle sieben Ansichten lokal in Edge bei 1440 und 390 Pixeln geprüft. Suche, Vergleich, Merkliste, Verpflichtung, Handgeld, Verlängerung, Auflösung, Vereinsberechtigungen, Trainingsjob mit wiederholtem Lauf und Kalkulation geprüft. Mitarbeitermarkt über die angemeldete Oberfläche und Einstellungen im AdminCenter geprüft. Fanshop-Synergie in der Umsatzformel sowie Vorrang manueller Ticketpreise geprüft. Migration 202611260007 zweimal ausgeführt. Mitarbeiter-IDs, bestehende Verträge und Profile bei der Markterfrischung geprüft. Fortbildung, Saisonwechsel, delegierte Berichte und Schriftkontrast im angemeldeten Spiel bei 1440 und 390 Pixeln geprüft. Sichtprüfung auf STRATO steht aus.",
    "history": [
      {"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"2.2","to":"2.2.1"},"jugendaufstellung":{"from":"Manuell oder Trainersteuerung im einzelnen Spiel","to":"Delegation in der Mitarbeiterzentrale mit Vorschau oder automatischer Aufstellung. MariaDB 11.8.10 bestätigt Vorschau ohne Speicherung, automatische Aufstellung beim Anstoß und Vorrang gespeicherter Startelfen."}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":null,"to":"revision"}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.1"},"description":{"from":"36 Positionen","to":"39 Positionen, individuelle Profile, Karriereverlauf und vier delegierbare Berichte"}}},
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"title":{"from":"Mitarbeiterzentrale 2.1","to":"Mitarbeiterzentrale 2.2"},"version":{"from":"2.1","to":"2.2"},"description":{"from":"Sechs Abteilungen, 39 Positionen und sieben Ansichten für den Mitarbeiterstab. Markt, Merkliste, Verträge, delegiertes Training und Regeneration, automatische Eintrittspreise und Empfehlungen zu Wartung, Spielerverträgen, Scouting und Ticketing, bestehende Mitarbeitereffekte und Vorstandsdaten laufen über die Mitarbeiterzentrale.","to":"Sechs Abteilungen, 39 Positionen und sieben Ansichten für den Mitarbeiterstab. Markt, Merkliste, Verträge, delegiertes Training und Regeneration, automatische Eintrittspreise und Empfehlungen zu Wartung, Spielerverträgen, Scouting und Ticketing, bestehende Mitarbeitereffekte und Vorstandsdaten laufen über die Mitarbeiterzentrale. Beschäftigungsstationen und Verlängerungen stehen im Mitarbeiterprofil. Produktions-, Trainings- und Fanaktionsvorschläge können im Büro und in den jeweiligen Fachbereichen entschieden werden."},"next":{"from":"Zusätzliche automatische Aufgaben für Transferabschlüsse, Live-Eingriffe und Dauerkarten, weitere Gebäudesynergien, KI-Einstellungen und Abwerbung ergänzen. Reiseberichte sind integriert. Ein eigenständiges Modell für Reisekosten und reisebedingte Ermüdung steht aus. Die Fanshop-Synergie berücksichtigt Marketing, Verkaufsstärke, Gebäudestufe und Zustand.","to":"Zusätzliche automatische Aufgaben für Transferabschlüsse, Live-Eingriffe und Dauerkarten, weitere Gebäudesynergien, KI-Einstellungen und Abwerbung ergänzen. Reiseberichte sind integriert. Ein eigenständiges Modell für Reisekosten und reisebedingte Ermüdung steht aus. Die Fanshop-Synergie berücksichtigt Marketing, Verkaufsstärke, Gebäudestufe und Zustand. Weitere Fachaufgaben an eine gemeinsame Genehmigung und bestätigte Delegation anbinden."}}}
    ]
  },
  "club-culture": {
    "title": "Vereinsbeziehungen & Fankultur",
    "category": "Fans & Vereinsgeschichte",
    "description": "Sieben Ansichten für Partnervereine, Vereinsbeziehungen, Rivalitäten, Fanclubs, Anfragen und die Chronik. Der Hintergrundjob verarbeitet dokumentierte Begegnungen und entwickelt Fanclubs aus der bestehenden Fanbasis. Vereinsanfragen werden im Büro angezeigt. Vereinsmanager können Fanclublogos im jeweiligen Profil verwalten.",
    "status": "integrated",
    "version": "1.0.2",
    "position": 146,
    "public": false,
    "updated": "2026-11-28",
    "priority": "normal",
    "next": "Auf STRATO migrieren und abnehmen. Fanclub-Ticketkontingente, gezielte Fanshop- und Scouting-Vorteile, gemeinsame Marketingvereinbarungen, Import realer Fanclubs und vollständige Langzeitsimulation aller Fachwirkungen ergänzen.",
    "tests": "MySQL 8.0 lokal. Wiederholbare Migration, Gründung, Monatswachstum, Rückgang, Fanbasisgrenze, Anerkennung und Vereinsgrenzen geprüft. Gegenseitige Zustimmung bei Anfragen und Auflösung, Ablehnung bei managerlosem Verein, Entstehung einer Rivalität aus mehreren Begegnungen und wiederholte Verarbeitung geprüft. Historisches Derby und Fanclub über die Admin-Schreiblogik angelegt und bearbeitet. Alle sieben Ansichten sowie Antrag, Derbyprofil und Verknüpfung zur gezielten Fanaktion in Edge geprüft. Übersicht bei 1500, 900 und 390 Pixeln geprüft. In Version 1.0.1 die Filter nach Land, Liga und Name, betreute und unbetreute Treffer, Leerzustand, Zurücksetzen und die Bilddarstellung ohne geplantes Derby in Edge geprüft. Eine produktive Abnahme steht aus.",
    "history": [
      {"at":"2026-11-28","actor":"Projektstand","changes":{"status":{"from":null,"to":"integrated"}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"version":{"from":"1.0","to":"1.0.1"}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"version":{"from":"1.0.1","to":"1.0.2"},"description":{"from":"Sieben Ansichten für Partnervereine, Vereinsbeziehungen, Rivalitäten, Fanclubs, Anfragen und die Chronik. Der Hintergrundjob verarbeitet dokumentierte Begegnungen und entwickelt Fanclubs aus der bestehenden Fanbasis. Vereinsanfragen werden im Büro angezeigt.","to":"Sieben Ansichten für Partnervereine, Vereinsbeziehungen, Rivalitäten, Fanclubs, Anfragen und die Chronik. Der Hintergrundjob verarbeitet dokumentierte Begegnungen und entwickelt Fanclubs aus der bestehenden Fanbasis. Vereinsanfragen werden im Büro angezeigt. Vereinsmanager können Fanclublogos im jeweiligen Profil verwalten."}}}
    ]
  },
  "fans": {
    "title": "Fan-Zentrale 2.0",
    "category": "Fans & Vereinsgeschichte",
    "description": "Die Fan-Zentrale bündelt Fanstruktur, Erwartungen, eigene Veranstaltungen, Fanclubs, Ticketnachfrage und die Entwicklung über mehrere Saisons. Titel wirken befristet auf Sponsoring, Fanshop und Vorstand. Unterstützte Familientage nutzen vertraglich hinterlegte Sponsorenzuschüsse.",
    "status": "integrated",
    "version": "2.0",
    "position": 140,
    "public": true,
    "updated": "2026-11-27",
    "priority": "normal",
    "next": "Migration und Produktivabnahme auf STRATO. Mehrsaison-Balancing von Fanbindung, Fanclub-Wachstum und Auswirkungen auf Ticketnachfrage und Fanshop. Historische Auswertungen hängen von erfassten Saison- und Kapazitätsdaten ab. Produktivabnahme und Balancing über mehrere Saisons.",
    "tests": "Migration mit vorhandenen Fandaten und erneuter Ausführung geprüft. Acht Ansichten bei 1.440 und 390 Pixeln sowie AdminCenter im Browser geprüft. Fanaktion über das Frontend geplant und Kosten, Abschluss, Abklingzeit, einmalige Historienfortschreibung, Freigabe, Automatikbudget, Nachfrage über Kapazität, fehlende Kapazität und Rollback des Simulationsereignisses in der lokalen Datenbank geprüft.",
    "history": [
      {"at":"2026-11-26","actor":"Projektstand","changes":{"title":{"from":"Fans, Fanbindung & Vereinsumfeld","to":"Fan-Zentrale 2.0"},"status":{"from":"integrated","to":"revision"},"version":{"from":"","to":"2.0"}}},
      {"at":"2026-11-27","actor":"Projektstand","changes":{"status":{"from":"revision","to":"integrated"},"description":{"from":"Die Fan-Zentrale bündelt Fanstruktur, Erwartungen, eigene Veranstaltungen, Fanclubs, Ticketnachfrage und die Entwicklung über mehrere Saisons.","to":"Die Fan-Zentrale bündelt Fanstruktur, Erwartungen, eigene Veranstaltungen, Fanclubs, Ticketnachfrage und die Entwicklung über mehrere Saisons. Titel wirken befristet auf Sponsoring, Fanshop und Vorstand. Unterstützte Familientage nutzen vertraglich hinterlegte Sponsorenzuschüsse."},"next":{"from":"Migration und Produktivabnahme auf STRATO. Mehrsaison-Balancing von Fanbindung, Fanclub-Wachstum und Auswirkungen auf Ticketnachfrage und Fanshop. Historische Auswertungen hängen von erfassten Saison- und Kapazitätsdaten ab.","to":"Migration und Produktivabnahme auf STRATO. Mehrsaison-Balancing von Fanbindung, Fanclub-Wachstum und Auswirkungen auf Ticketnachfrage und Fanshop. Historische Auswertungen hängen von erfassten Saison- und Kapazitätsdaten ab. Produktivabnahme und Balancing über mehrere Saisons."}}}
    ]
  },
  "vereinsmuseum": {
    "title": "Vereinsmuseum & Titelhistorie",
    "category": "Fans & Vereinsgeschichte",
    "description": "Kuratierte Ausstellung sportlicher Erfolge, Vereinslegenden und besonderer Erinnerungsstücke. Sammlungen und Museum-Highlights basieren auf den vorhandenen RMD-Daten.",
    "status": "integrated",
    "version": "",
    "position": 145,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Historische Trikots mit dokumentierten Saisonreferenzen, weitere sportliche Erinnerungsstücke und zusätzliche Legendenquellen erschließen.",
    "tests": "ClubMuseumModel, ClubMuseumService und Museum-Historienmigration vorhanden."
  },
  "medien": {
    "title": "Royal Media 4.0",
    "category": "Medien & Community",
    "description": "Royal Media bündelt Vereinsartikel, Redaktionsartikel, Wettbewerbsmeldungen und Social-Beiträge im Medienfeed. Kompakte Filter und Wettbewerbsnavigation, Veröffentlichungen auf der Startseite und verknüpfte Spielinformationen. Der klassische Vereinsnews-Editor ist integriert. Das Transferzentrum zeigt tatsächliche Wechsel und journalistische Transferartikel.",
    "status": "partial",
    "version": "4.0.1",
    "position": 150,
    "public": true,
    "updated": "2026-12-19",
    "priority": "normal",
    "homepage": {"title":"Royal Media 2.0","group":"development","position":2,"date":"2026-12-14","summary":"Das Medienzentrum bekommt ein Nachrichtenportal, ein Transferzentrum mit veröffentlichten Transferverläufen, ein Magazin und einen überarbeiteten Social Feed."},
    "next": "Vollabnahme gemäß 4.0-Auftrag offen: vollständige Informationskarten einschließlich historischer Transfers und Sonderereignisse, eigenständige Wettbewerbs- und Transferdarstellungen, Social-Medienuploads und journalistische Account-Abonnements, AdminCenter-Veröffentlichungsdiagnose, alle Filterkombinationen bei umfangreichem Datenbestand und produktionsnahe End-to-End-Abnahme.",
    "tests": "Lokale MariaDB 11.8.10 und Edge: Übersicht, Alle Nachrichten, Vereinsnews, Transferzentrum, Social Feed und Vereinseditor bei 390, 768 und 1440 Pixeln. Sichtbarkeit eines Vereinsartikels unter Übersicht, Alle Nachrichten und Startseite, Verlinkung, Änderung und Rücknahme im Social Feed geprüft. Regression des ursprünglichen Vereinsnews-Editors und Editorial Engine mit Nachtsperre, Budget und Duplikaterkennung geprüft. 4.0.1: Transferzentrum, bestätigte Transfers, Transfergerüchte, Ticker und Gesamtfeed-Transferfilter mit Vereinsnews der Kategorie Transfer, allgemeiner Vereinsnews, einem tatsächlichen Transfer und einem redaktionellen Transferartikel unter MariaDB 11.8.10 geprüft. Die Vereinsnews bleiben unter Übersicht, Alle Nachrichten und Vereinsnews sichtbar. Edge bei 390, 768 und 1440 Pixeln geprüft. Vollständige Spielkarten- und STRATO-Abnahme offen.",
    "history": [{"at":"2026-12-14","actor":"Projektstand","changes":{"title":{"from":"Presse & Vereinsnachrichten","to":"Royal Media 2.0"},"status":{"from":"integrated","to":"partial"},"version":{"from":"","to":"2.0"},"umfang":{"from":"Interviews und Vereinsnachrichten","to":"Medienportal, Transferzentrum, Magazin, Social Feed, Spielberichte und separater redaktioneller Slider"}}},{"at":"2026-12-19","actor":"Projektstand","changes":{"version":{"from":"3.0.2","to":"3.0.3"},"umfang":{"from":"Teilweise geteilte Mediennavigation und ältere Ressortlayouts","to":"Gemeinsamer Portalrahmen, einheitliche Karten und Filter, kanonische Artikelreferenzen und lokale Regressionstests"}}},{"at":"2026-12-19","actor":"Projektstand","changes":{"version":{"from":"3.0.3","to":"4.0"},"umfang":{"from":"Gemeinsame Navigation","to":"Gemischter Medienfeed und Startseitenintegration, kompakte Wettbewerbsnavigation und erweiterte Spielinformationen"}}},{"at":"2026-12-19","actor":"Projektstand","changes":{"version":{"from":"4.0","to":"4.0.1"},"umfang":{"from":"Vereinsnews der Transferkategorie im Transferzentrum","to":"Transferzentrum mit tatsächlichen Wechseln und redaktionellen Transfermeldungen"}}}]
  },
  "club-publishing": {
    "title": "RMD Club Media & Club Publishing Studio (Historie)",
    "category": "Medien & Community",
    "description": "Vereinsredaktion mit acht Veröffentlichungsformaten, einfachem Editor mit Direktupload und optionalem Designstudio. Vereinsbranding, Medienbibliothek, Versionshistorie, Unterschrift und Terminplanung. Anbindung an Vereinsnews und Social Feed. Im Editor lassen sich Spieler, Vereine, Begegnungen, Wettbewerbe, Manager und Transfers aus dem Kontext des Beitragsvereins einfügen.",
    "status": "partial",
    "version": "1.3.0",
    "position": 151,
    "public": false,
    "updated": "2026-12-19",
    "priority": "normal",
    "homepage": {"summary":"Manager erstellen und planen Vereinsnews, Magazine und Pressemitteilungen im eigenen Vereinsdesign. Im einfachen Editor schreiben Manager direkt im Beitrag und fügen Bilder, Spielweltobjekte und Unterschriften am gewünschten Platz ein. Das Designstudio bietet freie Gestaltung und Seitenverwaltung."},
    "next": "Die Oberfläche und die automatische Studio-Veröffentlichung wurden stillgelegt. Migration 202612190001 übernimmt bestehende Inhalte, Quelldokumente und Versionen bleiben als Historie gespeichert.",
    "tests": "PHP- und JavaScript-Syntax, Twig-Kompilierung, Migration zweimal ausgeführt, acht Formate gespeichert, sofortige und geplante Veröffentlichung, Versionskonflikt, Vereinsrechte und eindeutige Aufrufe im isolierten MySQL-Test geprüft. Ergänzung 1.0.1: Grafikgeometrie, Sperren, Seiten, datenschutzbereinigte Vorlagen, Übernahme, Bewertungen, Favoriten, Meldungen, Aufrufe, Leser, Link-Kopien, Saisonfilter, Reaktionen, Kommentare und Follower in MySQL geprüft. Edge-Vorschau: Grafikmodus, Elemente hinzufügen und ziehen, Speichern, Vorschau sowie Community und Statistik bei fünf Fensterbreiten. Ergänzung 1.0.2: HTTP-Aufrufe auf MariaDB 11.8.10 für die Vereinsnews-Übersicht, das Vereinsarchiv, einen Artikel, Club Media sowie Studio, Editor, Community-Vorlagen, Statistik und den Einstieg ohne eigenen Verein geprüft. Ergänzung 1.1.0: 41 strukturierte Standardvorlagen auf acht Formate verteilt, gemeinsamer Vorschaurenderer, neue Vereinsnews-Ansicht und Suche für sechs Spielweltobjekte. Lokale HTTP-Prüfung mit MariaDB 11.8.10 für 41 Vorlagenaufrufe, Suche aller sechs Typen, gespeicherte Vereinszuordnung und Signatur, Entwurf, Duplikat, Archiv, Wiederherstellung und Löschung. Alle acht Formate gespeichert, geplant, Planung aufgehoben, veröffentlicht, Leseransicht, Vereinsnews und Royal Media aufgerufen, Veröffentlichung zurückgezogen und archiviert. Edge im echten lokalen Projekt: Objektwahl, Signatur, Blocklöschung, Speichern und 41 gerenderte Vorschauen sowie Vereinsnews und Vorlagenbibliothek bei 1440, 768 und 390 Pixeln geprüft. Ergänzung 1.2.0: Redaktionsübersicht mit aktuellen Projekten und Veröffentlichungen, grafische Vorlagen mit vorbereiteten Positionen und Stadionmotiven, Seitenminiaturen mit Duplikat und Reihenfolge, Signaturzeichnung mit Wiederverwendung, PNG/JPEG und mehrseitige Browser-PDFs. Lokal im Edge mit MariaDB 11.8.10 geprüft. Ergänzung 1.2.1: MariaDB 11.8.10 mit getrenntem Admin- und Managerkonto in einer Testspielwelt. Kontextfilter für Profis, Reserve, Jugend, Transfers, Spiele und Wettbewerbe, Header-Suche und Direktzugriff auf Hintergrundprofile für Admin und reguläres Managerkonto, Entwurf mit Objekt-ID und Darstellung sowie Ablehnung der Sofortveröffentlichung und Planung geprüft. Fällige Planung nach Wechsel eines Spielers in die Hintergrundspielwelt pausiert. In Edge bei 1440, 1024 und 390 Pixeln geprüft. Ergänzung 1.3.0: Lokaler Edge-Bruchpunkttest bei 1440, 768 und 390 Pixeln mit MariaDB 11.8.10. Titelbild vom Gerät, Zuschnitt, Einfügen per Zwischenablage, Galerie, eigener Spieler, direkte Bearbeitung, Verschieben, Duplizieren, Löschen, Unterschrift, Moduswechsel, automatisches Speichern, erneutes Öffnen, öffentliche Beitragsansicht, Transfermeldung, Spielbericht und bestätigte Vertragsverlängerung geprüft. Drag-and-drop im Editor mit Browserereignissen geprüft. Admin-Suche und Profilrechte zusätzlich regressionsgeprüft. Zielserver-Abnahme offen.",
    "history": [
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.0.1","to":"1.0.2"},"einstieg":{"from":"Leere Vereinsnews ohne Vereins-ID und PHP-Abbruch beim Studioaufruf","to":"Weiterleitung zur Vereinsnews-Übersicht und kompatible Modelle für Studio und Club Media"}}},
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.0.2","to":"1.1.0"},"umfang":{"from":"Acht einfache Standardlayouts und begrenzte Beitragsaktionen","to":"41 strukturierte Muster, neue Vereinsnews, erweiterte Beitragspflege und Spielweltobjektsuche"}}},
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.1.0","to":"1.2.0"},"umfang":{"to":"Redaktionsdashboard, vorbereitete Grafiklayouts, Seitenverwaltung, wiederverwendbare Signaturen und Gestaltungsexport"}}},
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.2.0","to":"1.2.1"},"umfang":{"from":"Allgemeine Objektsuche in den Blockeigenschaften","to":"Objektauswahl direkt am Block, Vereinskontext, geprüfter Admin-Suchbereich und separate Veröffentlichungsprüfung"}}},
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.2.1","to":"1.3.0"},"umfang":{"from":"Drei geöffnete Editorbereiche","to":"Einfacher Editor mit Einfügen im Beitrag, Direktupload, Ereignisvorlagen und optionalem Designstudio"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"umfang":{"from":"Eigenständiger Publishing-Editor","to":"Stillgelegt und durch die wiederhergestellten Vereinsnews ersetzt. Originaldokumente bleiben gesichert."}}}
    ]
  },
  "club-news-restoration": {
    "title": "Vereinsnews – Wiederherstellung und Stadium-Experience-Modernisierung",
    "category": "Medien & Community",
    "description": "Klassische Vereinsnews mit Übersicht, Titelbild, Vorschau, Entwürfen und den belegten Spieler-, Transfer- und Spielverknüpfungen im Royal-Matchday-Design.",
    "status": "partial",
    "version": "1.0.1",
    "position": 152,
    "public": false,
    "updated": "2026-12-19",
    "priority": "normal",
    "homepage": {"summary":"Vereinsnews im Stadion-Design mit Spieler- und Spielkarten, Titelbildern und direkter Veröffentlichung."},
    "next": "STRATO-Liveabnahme und Sichtprüfung historischer Studio-Spezialblöcke, gespeicherter Interaktionen und individueller Navigationseinstellungen. Ein Git-Verlauf für die historische Komplettabnahme lag im Arbeitsbereich nicht vor.",
    "tests": "MariaDB 11.8.10 und Edge lokal. Klassische Übersicht, Entwurf, Vorschau, Upload, Spieler- und Transferbezug, Spiel, Galerie, Veröffentlichung, Startseite, Royal Media, CSRF, getrennte Managerkonten, Löschung und responsive Breiten von 390 bis 1440 Pixeln geprüft. Die Studio-Übernahme zweimal ausgeführt und Beitrags-ID, Inhalt und Aufrufzahl geprüft. Lokale Neuinstallation des Schemas mit 276 registrierten Migrationen nach Ergänzung der Testkonfiguration erfolgreich. Version 1.0.1: CSS-Seitenklasse geprüft, klassischer Editor mit hellem Layout, Schreibfläche und verknüpften Inhalten in Edge bei 390 bis 1440 Pixeln geprüft.",
    "history": [{"at":"2026-12-19","actor":"Codex","changes":{"umfang":{"to":"Wiederherstellung des klassischen Ablaufs aus gesicherter Projektkopie und Übernahme der Studio-Inhalte ohne neue Beitrags-ID"}}},{"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"1.0.0","to":"1.0.1"},"oberfläche":{"to":"Aktive Stadium-Experience-Styles und heller Editor mit separatem Bereich für Titelbild und Verknüpfungen"}}}]
  },
  "community": {
    "title": "Forum 2.0 & Community-Chat",
    "category": "Medien & Community",
    "description": "Das Forum verbindet Diskussionen mit aktiven Wettbewerben und vollständigen Spieltagsberichten. Das Community-Team erhält eigene Arbeitsbereiche und redaktionelle Aufgaben mit verbindlichen Veröffentlichungsfristen.",
    "status": "revision",
    "version": "2.0.2-alpha",
    "position": 155,
    "public": true,
    "updated": "2026-12-22",
    "priority": "high",
    "next": "Migration und Wettbewerbsforen auf STRATO mit dem dortigen Datenbestand und den hinterlegten Wettbewerbslogos abnehmen.",
    "tests": "0.4.20: Nationale Hintergrundpokal-Foren vor und nach Synchronisierung ausgeblendet; ID bei Wiederaktivierung erhalten; Thema trotz verweigertem Lesestatus-INSERT lokal geöffnet. 0.4.19: Chat- und Forum-Endpunkte mit regulärer Anmeldung im Echtzeit-Probebetrieb lokal geprüft. Migrationen auf lokaler MariaDB 11.8.10, Hintergrundliga-Aktivierung und Archivierung, Rollen-/Vertretungswechsel, reale Chataktionen und CSRF, manuelle Veröffentlichung, automatischer Job, Fristen, Terminänderung, Forumfehler und Wiederholung erfolgreich geprüft. Edge: Aufgabenkarte gerendert und direkter Editoraufruf erfolgreich. Wettbewerbsforen: bestehende Beiträge und Board-IDs, Ligaaktivierung, Archivierung, wiederholbare Synchronisierung, Freigabe über fmTV und direkte Veröffentlichung aus dem Spielplan auf lokaler MariaDB geprüft. Ein erzwungener Veröffentlichungsfehler wurde beim nächsten Lauf behoben. Edge: Wettbewerbsübersicht, Unterforen, Auslosungsthema und mobiles Scrollen geprüft.",
    "history": [{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"","to":"2.0.0-alpha"},"status":{"from":"integrated","to":"revision"}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.0.0-alpha","to":"2.0.1-alpha"},"scope":{"from":"Wettbewerbsforum und Teamkanäle","to":"Aktive Ligen, Berichtspflichten, interaktive Chat-Aufgaben und TeamCenter-Fristen"}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.0.1-alpha","to":"2.0.2-alpha"},"scope":{"from":"Mehrstufige öffentliche Wettbewerbsforen","to":"Drei Hauptkategorien, kompakte Wettbewerbszeilen und Veröffentlichung offiziell gespeicherter Auslosungen"}}}]
  },
  "website": {
    "homepage": {"group":"complete","title":"Öffentliche Website"},
    "title": "Öffentliche Website 2.0",
    "category": "Öffentliche Projektwebsite",
    "description": "Die öffentliche Spielwelt zeigt verfügbare Vereine und Spielweltstatistiken. Zwei Wettbewerbsseiten erklären Ligastrukturen, Pokale, Nachwuchs, Verbände und Saisonablauf und enthalten fiktive Saisonbilanzen und zwei Beispielrechner. Die öffentliche Informationsseite Spieler & Spielerentwicklung erklärt RMD PlayerEvolution in sechs Reitern mit Spielerbeispielen, Vergleichstabellen, Karrieregrafiken und einem interaktiven Stärkerechner.",
    "status": "revision",
    "version": "2.0.5",
    "position": 160,
    "public": true,
    "updated": "2026-12-22",
    "priority": "normal",
    "next": "Abnahme auf dem Testserver mit den tatsächlichen veröffentlichten Vereinsangeboten und Spielweltkennzahlen. Abnahme der Registrierungsmodi und älteren redaktionellen Inhalte steht ebenfalls aus.",
    "tests": "2.0.5: Auf STRATO wurde beim Login ein Schreibverbot für public_site_rate_limits gemeldet. Die Zähler werden dateibasiert und anwendungsweit je Zeitfenster gespeichert. SQL-Fehler der Anmeldeaktion bleiben im Serverprotokoll. Lokaler HTTP-Test mit MariaDB 11.8.10 und verweigertem INSERT bestätigt den normalen Login, Übernahme des bisherigen Zählers, Folgesperre und geschützte Zählerdateien. STRATO-Installation steht aus. Lokale Prüfung der bestehenden Vereinsliste und Statistikansicht mit Testdaten, der früheren URLs und der Themenzuordnung. Alle vier Seiten bei 390 und 1920 Pixeln im Browser geprüft. Preisgeldberechnung, Auswahl und Rücksetzen fiktiver Finanzbeispiele wurden bereits im Browser geprüft. Das öffentliche Header-Logo wurde zuvor bei 320, 390, 768 und 1440 Pixeln geprüft. Zustelloptionen wurden auf MySQL 8.0.44 und MariaDB 10.4.32 geprüft. Öffentliche Spielerentwicklungsseite lokal mit MariaDB 11.8.10 in Edge bei 390, 768 und 1440 Pixeln geprüft. Navigation, sechs Reiter, direkte Links, Beispielbilder, Rechner mit beiden Positionen und Rücksetzen geprüft. STRATO-Abnahme offen.",
    "history": [
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"2.0.4","to":"2.0.5"},"login":{"to":"Dauerhaft gespeicherte Anmeldezähler ohne Schreibzugriff auf die Protokolltabelle"}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.0.1"},"headerlogo":{"from":"Projektname als Text bei leerer Logo-Einstellung","to":"Offizielles Royal-Matchday-Logo im öffentlichen Header"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2.0.1","to":"2.0.2"},"spielwelt":{"from":"Menü mit Live- und Verzeichnisansichten","to":"Vier öffentliche Informationsseiten mit festen Inhalten und Beispielrechnern"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2.0.2","to":"2.0.3"},"spielwelt":{"from":"Vier redaktionelle Infoseiten","to":"Zwei redaktionelle Wettbewerbsseiten, verfügbare Vereine und die öffentliche Saisonstatistik in voller Inhaltsbreite"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"2.0.3","to":"2.0.4"},"spielwelt":{"from":"Zwei redaktionelle Wettbewerbsseiten, verfügbare Vereine und Saisonstatistik","to":"Zusätzliche öffentliche Informationsseite Spieler & Spielerentwicklung mit sechs Reitern, Beispielgrafiken und Stärkerechner"}}}
    ]
  },
  "beitragseditor": {
    "title": "Beitragseditor & Medienbibliothek",
    "category": "Öffentliche Projektwebsite",
    "description": "Entwicklerbeiträge lassen sich mit einer beim Scrollen sichtbaren Werkzeugleiste bearbeiten. Fotos, Galerien und Videos lassen sich direkt vom Computer einfügen.",
    "status": "integrated",
    "version": "1.1.1",
    "position": 165,
    "public": false,
    "updated": "2026-12-04",
    "priority": "normal",
    "issues": "Bereits korrigiert: Zeilenumbrüche in der WebP-Antwort und fester Zuschnitt des Titelbildes in der Beitragsansicht. Das Titelbild wird im Originalformat skaliert. Der zweite Wix-Beitrag überschritt beim Kopieren beide HTML-Limits. Der Editor entfernt jetzt wiederholte Layoutangaben, bevor der Server den Inhalt bereinigt. Kopierte Absätze und Überschriften übernehmen ihre vorhandenen Leerzeilen ohne zusätzliche Standardabstände. Das gilt auch für gespeicherte Wix-Blöcke.",
    "next": "Auf STRATO Uploadlimits, Videowiedergabe, Galerie und Werkzeugleiste in langen Beiträgen abnehmen.",
    "tests": "Lokal in Edge geprüft: formatierte Zwischenablage, Wix-srcset, Bilder, private Entwürfe und speicherbare Formatierung. Version 1.1 mit langer Editorseite auf Desktop und Tablet, Fettschrift und Trennlinie mitten im Text, Galerie aus zwei lokalen Dateien, direktem WebM-Upload, erneut geöffnetem Entwurf und Videowiedergabe im öffentlichen Mobilbeitrag geprüft. Private Entwurfsvideos und Admin-Vorschau sind ohne Berechtigung nicht abrufbar. Gültige und ungültige Byte-Bereiche lokal geprüft. Version 1.1.1: Bestätigtes Löschen im AdminCenter mit Rückkehr zur Beitragsliste, erhaltenem internem Versionsstand und 404 beim alten öffentlichen Artikellink lokal mit Edge und MariaDB geprüft.",
    "history": [
      {
        "at": "2026-11-26",
        "actor": "Projektstand",
        "changes": {"status": {"from": "integrated", "to": "testing"}}
      },
      {
        "at": "2026-11-28",
        "actor": "Projektstand",
        "changes": {
          "status": {"from":"testing","to":"integrated"},
          "Umfang": {"from":"Einzelbild-Upload und Linkdialoge","to":"Feste Werkzeugleiste, lokaler Galerie-Upload und MP4/WebM-Videos im Beitrag"}
        }
      },
      {"at":"2026-12-04","actor":"Projektstand","changes":{"version":{"from":"1.1","to":"1.1.1"}}}
    ]
  },
  "roadmap": {
    "homepage": {"group":"complete","date":"2026-12-13","position":3},
    "title": "Öffentliche & interne Entwicklungsroadmap",
    "category": "Öffentliche Projektwebsite",
    "description": "Die Community sieht den Stand des Projekts. Freigegebene Einträge erscheinen direkt aus der Verwaltung.",
    "status": "testing",
    "version": "1.2",
    "position": 170,
    "public": true,
    "updated": "2026-12-14",
    "priority": "high",
    "next": "Auslieferung und redaktionelle Abnahme auf dem Testserver.",
    "tests": "Lokal in Edge und MariaDB geprüft: Statuswechsel, Sichtbarkeit, Änderungshistorie, Dubletten, konkurrierende Bearbeitung, bestehende Roadmap- und FAQ-Daten, mobile Anzeige und Schutz interner Daten. Startseitenauswahl lokal mit veröffentlichten Einträgen, Statuswechseln, Datumsreihenfolge und dauerhaft angezeigter Testsaison geprüft. Edge bei 390 und 1440 Pixeln prüft drei Gruppen mit je fünf Einträgen, Punktmarkierungen, kombinierte Entwicklungsschwerpunkte und die Rotation mit oben fixierter Testsaison. Abnahme auf dem gehosteten Testserver offen.",
    "history": [
      {"at":"2026-12-14","actor":"Codex","changes":{"version":{"from":"1.1","to":"1.2"},"umfang":{"from":"Drei nummerierte Einträge je Gruppe","to":"Fünf unnummerierte Einträge je Gruppe, aktuelle Awards und Admin-Panel sowie gemeinsamer Punkt für Match-Engine und Liveticker"}}},
      {"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"1.0","to":"1.1"},"umfang":{"from":"Prioritäten und Anheftung in der Startseitenübersicht","to":"Drei Plätze je Bereich nach Aktualität, feste Anzeige der gestarteten Testsaison"}}},
      {
        "at": "2026-11-26",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "testing"
          }
        }
      }
    ]
  },
  "rmd-public-feature-center": {
    "title": "Öffentliche Roadmap & Feature Center 2.2",
    "category": "Öffentliche Projektwebsite",
    "description": "Gemeinsame Präsentationsdaten für Startseite, öffentliche Roadmap und Feature Center. Die Startseiten-Roadmap steht kompakt neben den Projektneuigkeiten. Öffentliche Ansichten zeigen Projektphasen ohne technische Statusetiketten. Technischer Entwicklungsstand und Veröffentlichung sind getrennt.",
    "status": "integrated",
    "version": "2.2",
    "position": 171,
    "public": false,
    "release": "draft",
    "updated": "2026-12-03",
    "priority": "high",
    "public_title": "Roadmap & Feature Center",
    "public_summary": "Verfolge den Entwicklungsstand und öffne die wichtigsten Bereiche des Managers direkt im Feature-Katalog.",
    "next": "Abnahme auf STRATO, redaktionelle Freigabe der vorbereiteten Award-Teilfunktionen und Zuordnung freigegebener Originalscreenshots.",
    "tests": "Lokal in MySQL 8.0.46 geprüft: neuer Feature-Eintrag, Medienfreigabe, zeitgesteuerter Eintrag, Rückstufung, Hervorhebung und private Felder. Edge bei 320, 390, 768 und 1600 Pixeln: Startseitenbereiche, kombinierte Roadmap-Filter, Suche, Detailfenster, Escape, Direktlink und Browsernavigation. Admin-Formular, gespeicherter Kategorieentwurf und geschützte Vorschau im lokalen Testaufbau geprüft. 2.1: Desktop-Nachbarschaft und mobile Reihenfolge, schlanke Roadmap, öffentliche Phasenfilter, Feature-Direktlinks und entfernte Suchfelder sowie die weiterhin wirksame interne Veröffentlichung in Edge und MySQL 8.0.46 geprüft.",
    "history": [
      {
        "at": "2026-12-03",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "integrated"
          }
        }
      },
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.1"},"umfang":{"from":"Ausführliche Roadmap-Vorschau, Suche und Statusetiketten","to":"Kompakte Roadmap neben Projektneuigkeiten, öffentliche Projektphasen und bereinigtes Feature Center und Entwicklertagebuch."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.1","to":"2.2"},"umfang":{"from":"Sichtbare öffentliche Filterleisten und verlinkte Roadmap-Titel","to":"Filterleisten im Entwicklertagebuch und auf der öffentlichen Roadmap entfernt. Roadmap-Einträge erscheinen als farblich erkennbare, nicht verlinkte Zeitleiste. Drei Titelbilder des Feature Centers thematisch korrigiert."}}}
    ]
  },
  "spielerdaten": {
    "title": "Spielerdaten & Importer",
    "category": "Administration & Daten",
    "description": "Externe Kader- und Leistungsdaten helfen, Spielerinformationen für die Spielwelt aufzubereiten.",
    "status": "revision",
    "version": "2026.12.32",
    "position": 180,
    "public": false,
    "updated": "2026-12-20",
    "priority": "normal",
    "next": "Aktuellen TestWS-Bestand über die globale Bestandsprüfung abnehmen. Paderborn und Osnabrück mit Originalquellen prüfen und Ausgangsbewertungen erst nach Freigabe übernehmen. LQI für die nachweislich zugeordneten polnischen Vereine abstimmen. Ingame-Balancing ausstehend. Vereinsimport mit originalen Juventus-Quellen und separaten Reserve-Nachimport auf STRATO abnehmen. Kalibrierung der Import-Ersatzstärken mit weiteren belegten Wettbewerben fortführen. Fehlende Spielerbilder auf STRATO über den korrigierten TM-Kadercheck nachziehen und die verbleibenden Quellenfehler prüfen. Vollständige administrative Filter und Herkunft manueller Marktwertänderungen weiter prüfen.",
    "tests": "2026.12.32 lokal unter MariaDB geprüft. Erstimport von 26 Profis und 24 Jugendspielern, vollständige Transfermarkt-Nebenpositionen in beiden Tabellen, Korrektur von Bestandsdaten per Profilquelltext und Wiederholung ohne Duplikate. 2026.12.31 / Rating 3.3: MariaDB 11.8.10, 19 Profiligen und 19 Jugendprofile sowie alle aktiven realen Referenzen der lokalen Datenbank aufgelöst. 4.750 reproduzierbare Jugendstichproben und 250 Potenzialprofile geprüft. 26 RWO-Profis aus Original-TM-HTML analysiert, sechs bestätigte Stärken aus Screenshotdaten nachgebildet. Sechs Jugendfälle mit synthetischen Geburtsdaten und IDs geprüft. FMInside-Archivwechsel mit bestehendem Verein sowie veraltete Vorschau getestet. Wiederimport 26 Profis und 24 Jugendspieler ohne Dubletten. Testwelt-Schnelllauf mit 410 Vereinen, 10.660 Profis und 9.840 Jugendspielern abgeschlossen. Vier Scouting-Archetypen hinsichtlich Potenzialgrenzen geprüft. Reale internationale FMInside-Stichproben, produktiver RWO-Bestand, Langzeitsimulationen und vollständige Admin-Abnahme bleiben offen. 2026.12.30: MariaDB 11.8.10, 26 Profi- und 24 U19-Spieler mit verwaisten Transfermarkt-Zuordnungen über die regulären Kaderimportfunktionen importiert. Alle 50 Kaderdatensätze und neu verknüpften Quellenkennungen geprüft. Wiederholung ohne Duplikate, bestehende gültige Zuordnung bleibt geschützt. STRATO-Nachimport Oberhausen ausstehend. 39.600 Kombinationen über die volle Stärkeskala geprüft, 39.004 exakte Zielwerte und 596 ausgewiesene Konflikte, keine Abweichung im niedrigen Stärkebereich. Weitere 20.385 Profile mit allen 103 Spielstilen, davon 19.505 exakt und 880 ausgewiesene Konflikte. Unter 942.300 Einzelattributen lagen 55 bei 100. Vier nachgebildete Referenzspieler trafen ihre Zielstärke. Achtjährige Verlaufstests und 4.224 Positionsbewertungen geprüft. Edge und MySQL 8 mit lokalen Quellen für kombinierten Import, Nachimporte, Vereinslauf, Wiederaufnahme und Wiederherstellung geprüft. Jugendcamp, Übernahme eines gescouteten Torwartprofils und Akademieaufstieg mit synchronen Positions- und Globalwerten auf MySQL 8 geprüft. Vergleich der Match-Engine in 48 Partien je Stand. Bei ausgeglichenen Kadern 41 zu 34 Tore, bei ungleichen Kadern 76 zu 102 Tore. Nach Feinabstimmung beide Profilmatrizen erneut geprüft, Zielstärken unverändert. Edge und MySQL mit 32 Spielerzeilen testen Kaderexport, Rechte, Bestätigung und beide Sammelaktionen. 78 Exportprofile aus Bayern und Oberhausen nachgebildet. Bei 14 abgegrenzten Defensiv- und Abschlussattributen sank die Anzahl von Einzelwerten 1 in der Nachbildung von 169 auf 8. Alle 78 Zielstärken und Spielstile erhalten. Die Profilmatrizen ergaben dieselben Treffer- und Konfliktzahlen wie zuvor. Der CSV-Test auf MySQL 8.0.44 bestätigt Einsatzrollen ab fünf abgeschlossenen Pflichtspielen und eine gesonderte Meldung bei Abfragefehlern. PlayerRating 3.0: neun RMD-Kaderexporte mit 249 Profis ausgewertet. Für 39 reale Wettbewerbe der Saison 2026/27 sind 644 Erstmannschaftszuordnungen anhand der öffentlichen Teilnehmerlisten hinterlegt. Lokal auf MySQL 8.0.44 wurden wiederholbare Migration, LQI-Versionierung, Trennung von RMD-Ligazuweisung und realer Liga, Vorschau, spielerbezogene Bewertungsquellen, Positionsbesetzung, Leih-Ausschluss und Kader-CSV geprüft. 10.000 Ergebnissimulationen und 180 Detailspiele mit synthetischen Testkadern in der Standard-Match-Engine durchgeführt. Im Extremfall 88 gegen 37 erzielte die stärkere Seite 1.666 Siege in 1.666 Spielen, bei 7,77 eigenen Toren je Partie. Das Balancing großer Abstände ist damit nicht abgenommen. Produktivbewertung, vollständige Datenkalibrierung und TestWS-Abnahme stehen aus. Decimal Strength lokal: MySQL 8.0.44 übernimmt Ganzzahlen, vorhandene Dezimalwerte, NULL, Sonderwerte und historische Datensätze verlustfrei. Teilmigrierte Testdaten und Wiederholung wurden geprüft. 13 vorgegebene Stärken geprüft, 156 Attributprofile innerhalb von 0,1. Neuer Spielerimport mit FMInside sowie Fallback, Kader-CSV mit vier Dezimalstellen, öffentliche Rundung und Filtergrenzen geprüft. 168 Laborpartien mit beiden Match-Strategien und allen sieben Dezimalabständen durchgeführt. In kontrollierten Vergleichen änderte sich die berechnete Mannschaftsstärke bereits bei 0,1 Abstand. Das Balancing großer Unterschiede bleibt offen. PlayerRating 3.1: FMInside-Identität, Namensfelder und Kaderbereiche mit nachgebildeten HTML-Quellen geprüft. MySQL 8.0.44 bestätigt Namensmigration, Identitätszuordnung, geschützte Profikader-Neubewertung, Wiederaufnahme nach einem Datenbankfehler im zweiten Batch und Rücksetzung. Die 156 Dezimalprofile und der Kader-CSV-Export bestanden erneut. In der finalen Testfassung liefen 584 Detailspiele über 17 synthetische Szenarien in beiden Strategien und zusätzlich 1.000 Ergebnisläufe für 88 gegen 37. Im 500er-Lauf Standard: 492 Favoritensiege, 7 Unentschieden, 1 Außenseitersieg, 4,80 zu 0,19 Tore je Partie. In der räumlichen Strategie: 489 Favoritensiege, 11 Unentschieden, 0 Außenseitersiege, 4,66 zu 0,08 Tore je Partie. Außenseiterquote, reale Referenzkader, vollständige Simulationsmatrix und Produktivabnahme stehen aus. Dezimalmigration 202612110003 auf MariaDB 11.8.10 reproduziert und behoben. Erneuter Lauf über das Migrationsregister, NULL- und numerische Standardwerte, teilweiser Vorlauf und unveränderte Bestandsdaten lokal geprüft. Regression auf MySQL 8.0.44 bestanden. Korrektur lokal geprüft: gerenderte Profil- und Attributansicht mit Dezimalkomma, Edge-Rendering bei mobiler und Desktop-Breite, gerenderte FMInside-Vorschau mit tatsächlicher Übernahme und Rücksetzung, Gruppenfreigabe nach Liga und Vereinsfamilie mit Reserve und Jugend. Ein Verein mit laufendem Spiel pausiert, andere Vereine werden weiter verarbeitet. Weitere sichtbare Stärkefelder in Manageransichten nutzen die zentralen Formate. Beide Matchstrategien in 3.024 Detailspielen über 17 Konstellationen geprüft. Zusätzlich 10.000 Läufe für 88 gegen 37 abgeschlossen. Standardstrategie 4.912 Siege, 78 Remis und 10 Niederlagen des Favoriten bei 4,48 zu 0,19 Toren. Räumliche Strategie 4.737 Siege, 230 Remis und 33 Niederlagen des Favoriten bei 3,32 zu 0,13 Toren. Bis zur Umstellung auf Ingame-Tests wurden in der letzten Ergebnisreihe 45.700 Läufe gespeichert, einschließlich der 10.000 Läufe für 88 gegen 37. Aktuelle Bewertungskorrektur lokal auf MySQL 8.0.44 geprüft. Datierter Transfermarkt-Wert greift ohne Leistungsdaten. FMInside-Nachimport und separate Vorschau verwenden dieselbe Zielstärke. Ein RMD-Transfer ändert die belegte reale Ligareferenz nicht. Einzelspieler und getrennte Kaderbereiche lassen sich auswählen. Öffentliche Kaderdurchschnitte 75,2 und 76,1 sowie der Künstlername ohne Platzhalter wurden gerendert geprüft. Barcelona-Originalquelle, neun reale Referenzbewertungen und TestWS-Abnahme stehen aus. PlayerRating 3.1.1 lokal auf MySQL 8.0.44 mit sechs nachgebildeten Altdatensätzen aus dem Bayern-Export geprüft. Gespeicherte Transfermarkt-Belege und ausdrücklich freigegebene Bestandsmarktwerte werden getrennt ausgewiesen. Lokale Vorschauläufe ohne Quellenabruf, Erhalt der Marktwerte, Rücksetzung, Altquellen in der Ligastichprobe sowie Schwellenwert und Kadertrennung geprüft. PotentialRating 1.0 lokal auf MySQL 8.0.44 geprüft, einschließlich dezimaler FMInside-Spaltenmigration, getrennter Kaderbereiche im Nachimport, Vorauswahl und gesonderter Freigabe über sechs Punkte, Transaktionen und Rücksetzung. Neun Spieler mit den angegebenen Quellenwerten und exportierten Attributen gegen die vorherige Modellfassung verglichen. Neun Kaderexporte als Ausgangsbasis ausgewertet. Für vier Vereine war eine Teilbewertung möglich. Vollständige Quellenabdeckung und empirische Kalibrierung bleiben offen. FMInside-Quellarchiv lokal auf MySQL 8.0.44 geprüft: drei getrennte Kaderbereiche, Kompression, Prüfsummen, Wiederverarbeitung, Schutz vor unvollständigem HTML, veralteter Löschanfrage und fehlgeschlagenem Abruf. Namensabgleich und dauerhafte Zuordnung mit nachgebildeten Fermín- und Arsenal-Profildaten geprüft. Marktwertpfad für zehn Referenzfälle nachgerechnet. Vorschaukurve an zwölf Konzeptbereichen geprüft. Produktive Kaderabnahme und empirische Marktwertkalibrierung offen. Sitzungsschreibfehler mit binärem Archivinhalt lokal auf MySQL 8.0.44 reproduziert. HTTP-Vorschau, bestätigter Nachimport, erneuter Archivabruf und gespeicherte Identität mit nachgebildeten Fermín-Daten geprüft. Abgelaufene oder wiederverwendete Tokens und Zugriff aus einer zweiten Anmeldung werden abgewiesen. Marktwertkurve an zwölf Konzeptbereichen und weiteren Randwerten geprüft. 249 Profis aus neun Exporten erfasst. Für zehn liegen die für eine Teilprojektion benötigten Referenzwerte vor. Vollständig gespeicherte Originalquellen, insbesondere Arsenal-Kaderexport und Leistungsdaten, sowie TestWS-Abnahme fehlen. Bestandsprüfung und administrative Neufestlegung lokal auf MySQL 8.0.44 geprüft. Unveränderte Saisonmarker lassen die reguläre Vorschau zu. Belegte Änderungen sperren den regulären Modus und werden in der ausdrücklichen Neufestlegung als bisheriger Stand ausgewiesen. 32 Paderborner und 26 Osnabrücker aus den Exporten mit nachgebildeten Bewertungsquellen geprüft. Sammelvorschau ohne Spieleränderung, gesonderte Freigabe, Übernahme mit erhaltenem Entwicklungsprotokoll und Rücksetzung geprüft. Weitere Fälle aus der Challenge League und Scottish League Two sowie ergänzbare und widersprüchliche Ligabelege geprüft. Im Datenbankbackup vom Oktober wurden 292 Hauptvereine geprüft. Alle haben nach Ergänzung eindeutige reale Saisonbelege. Für zwölf polnische Vereine fehlt ein aktiver LQI. Aktueller TestWS-Datenbestand steht für die Abnahme aus. MySQL 8.0.44 und MariaDB 11.8.10 mit nachgebildeten Mannschaftslinks, U18 und gemischter U20, mehrsprachigen Geburtsdaten, Profilfeldern, wiederholbarem Profi- und Jugendimport, Dublettenschutz über Kaderbereiche, schreibfreier Vorschau, Bestandsergänzung und reproduzierbaren Fallback-Stärken geprüft. Korrektur des Vereinsimports lokal auf MySQL 8.0.44 mit 29 Transfermarkt- und 135 FMInside-Zeilen aus den Juventus-Originalquellen geprüft. Bestätigtes Geburtsdatum, persistente Quellzuordnung, Marktwert und FM-Rohwerte, Jonathan Davids Ausschluss, abgewählte Bestätigung, Mehrdeutigkeit, widersprüchliches Geburtsdatum und wiederholbarer Import geprüft. Weitere Transfermarkt-Kader aus Barcelona und Bayern eingelesen. Genehmigte Reserve und U20-Jugendquelle mit nachgebildeten Daten geprüft. Edge prüfte die Sammelauswahl mit lokalen Formular-Testdaten und auch ausgeblendeten Zeilen. Erneute Korrektur lokal auf MySQL 8.0.44 mit Juventus-Profikader, realem Transfermarkt-U20-Kader und mitgelieferter FMInside-Datei geprüft. Sebastiano Nava wird ohne FMInside-Einzelprofil zugeordnet. U20 ist Jugendquelle und reguläre Vorschau sowie Speicherung enthalten keine Reserve. Nachwuchsreihenfolge und Sperre des separaten Reserveimports ohne genehmigten Kader geprüft. Ganzzahl- und Dezimal-Speicherung stimmen mit der Vorschau überein, auch bei abgewählter FMInside-Identität. Ersatzwerte mit Juventus, Barcelona und Bayern geprüft. Wiederholung ohne Duplikate. Lokaler Edge-Test für Sammelauswahl. STRATO-Abnahme offen. Importvorschau im AdminCenter überarbeitet. Lokale MySQL-8.0.44-Vorschauen mit Originalkadern von Juventus und Anderlecht gerendert. Edge prüfte Desktop, Mobilansicht, aufgeklappte Attribute und Leihdaten, FMInside-Potenzialband, fehlenden Marktwert und Geburtstag, Konflikt, Sammelauswahl, Filter, Sortierung, Spalten, CSV, Tabellenkopf und Bestätigungsdialog. Identische Formulardaten für Juventus vor und nach dem UI-Umbau. Serverseitiger Importpfad bytegleich. Der lokale Importvergleich bestätigt die bisherigen Stärken, Potenziale und die Dublettenvermeidung. STRATO-UI-Abnahme ausstehend. Bestätigbare FMInside-Zuordnungen sind im Vereinsimport vorausgewählt. Mannschaftstabs kennzeichnen abgewählte Bestätigungen und Probleme im zugehörigen Kader. Die bestehende Sperre für nicht bestätigbare Zuordnungen bleibt wirksam. Nebenpositionen lokal mit Juventus-Originalquellen und MySQL 8.0.44 geprüft. Kerim Alajbegović erhält bei bestätigter FMInside-Identität LS und OM in Vorschau und Speicherung. Der Bewertungsplan bleibt beim Ergänzen der Positionen identisch. Die gezielte Bestandskorrektur ergänzt nur Positionsfelder. Lokale Twig- und Edge-Prüfungen bestätigen Flaggen, Text-Fallback, Dezimalformat, Fünf-Sterne-Anzeige sowie Formularauswahl und Positionswechsel nach Identitätsbestätigung. Die Testdaten rechnen Kerim mit 70,0 Stärke und 81,5 Potenzial. Die Abnahme der produktiven 72,1 und 82,6 mit der STRATO-Ligareferenz bleibt offen. Bildimport-Korrektur: elf lokale Prüfungen für CDN-URL, Spieler-ID, Platzhalter, Lazy-Loading, Profil-Fallback, fehlende und beschädigte Datei sowie Wiederverwendung einer gültigen lokalen Datei bestanden. Produktive Bildbestände und tatsächliche CDN-Antworten auf STRATO sind noch abzunehmen.",
    "history": [{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2026.12.31","to":"2026.12.32"},"umfang":{"to":"Nebenpositionen aus Profilen und gebündelten Transfermarkt-Daten ergänzen. Bestandsabgleich per Spieler-ID im Importer."}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2026.12.30","to":"2026.12.31"},"umfang":{"to":"Bewertungsmodell 3.3 mit nationalen Nachwuchsreferenzen, altersabhängigen Ersatzbewertungen, FMInside-Schutz, Potenzialvariation, angepasster Testwelt und Quellarchiv-Nachimportkorrektur. Empirische Kalibrierung offen."}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2026.12.29","to":"2026.12.30"},"import":{"to":"Wiederimport nach gelöschten internen Spielern mit Wiederverwendung verwaister Transfermarkt-Zuordnungen und konkreten Konfliktmeldungen"}}},
      {"at":"2026-12-19","actor":"Codex","changes":{"version":{"from":"2026.12.28","to":"2026.12.29"},"bildimport":{"to":"Verifizierte Bild-URLs, CDN-Fallback, lokale Dateiprüfung, gezielter Nachimport mit Fehlerliste"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.27","to":"2026.12.28"},"umfang":{"from":"Identitätsbestätigung und Mannschaftshinweise in der Importvorschau","to":"Belegte Nebenpositionen in Importvorschau und Speicherung, gezielte Bestandskorrektur sowie gemeinsame Nationalitätsanzeige"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.26","to":"2026.12.27"},"umfang":{"from":"Vorauswahl eindeutiger Identitäten und Hinweise in Spielerzeilen","to":"Vorauswahl bestätigbarer Identitäten und Prüfhinweise am Mannschaftstab"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.25","to":"2026.12.26"},"umfang":{"from":"Importvorschau mit untereinanderliegenden Kadertabellen.","to":"Mannschaftstabs, kompakte Vergleichstabelle, aufklappbare Details und separate Importdiagnose im bestehenden AdminCenter."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.24","to":"2026.12.25"},"umfang":{"from":"Gemeinsamer Vereinsimport mit mehreren Nebenmannschaftsquellen und getrennten Bewertungsvorschauen.","to":"Eine Nachwuchsquelle, separater Reserve-Nachimport, quellenübergreifende Identität und ein Bewertungsplan für Vorschau und Speicherung."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.23","to":"2026.12.24"},"umfang":{"from":"Smart Import 2.0 mit bestätigtem Geburtsdatum und Bewertungsfallback.","to":"Quellengestützter Kaderabgleich, persistente Identität und Sammelauswahl für den Vereinsimport."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2026.12.22","to":"2026.12.23"},"umfang":{"from":"Gemeinsame Vereinsimportvorschau und bestehende Ausgangsbewertung.","to":"Smart Import 2.0 mit bestätigtem Geburtsdatum, Quellenfallback und 0 Euro bei fehlendem Marktwert."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"","to":"2026.12"},"umfang":{"from":"Transfermarkt und historische Spielerbewertung","to":"Player Data Engine mit getrennten FMInside-Quellenständen, Transfermarkt-Zuordnung, Attribut-Mapping und Vorsaison-Neuinitialisierung."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"quellen":{"from":"Sofascore-Zuordnung im Vereinsimport","to":"Aktiver Vereinsimport mit Transfermarkt und FMInside. Frühere Sofascore-Bewertungen archiviert."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12","to":"2026.12.1"},"umfang":{"from":"Player Data Engine mit getrenntem Quellimport","to":"Gemeinsame Quellenmaske im Vereinsimport, FMInside-Nachimporte für Bestandsvereine und optionale Sofascore-Referenzdaten."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.1","to":"2026.12.2"},"umfang":{"from":"Einzelne FMInside-Spielerprofile ergänzen","to":"Kaderprofile vor der Vorschau gesammelt laden, vorhandene Profile wiederverwenden und ganze Kader als Profil-ZIP ergänzen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.2","to":"2026.12.3"},"fehlerkorrektur":{"from":"TEXT-Sitzungsspalte weist größere Kaderentwürfe ab","to":"Migration auf MEDIUMTEXT. MySQL-8-Speicherfehler mit einer Vorschau für 82 Spieler reproduziert. Vorhandene Sitzung und vollständiger Entwurf nach der Migration geprüft. TestWS-Abnahme offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.3","to":"2026.12.4"},"nachimport":{"from":"Voreingestellter Importmodus und allgemeine Erfolgsmeldung","to":"Explizite Moduswahl und sichtbare Zahl geänderter Stärken. Edge-Formular und MySQL-8-Test bestätigen die Speicherung von Kanes Stärke 94 aus der Kaderliste im Modus für ausgewählte Spielwerte. TestWS-Abnahme offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.4","to":"2026.12.5"},"attribute":{"from":"Fehlende Attribute hingen an FMInside-Profilen","to":"RMD Attribute Generation Engine mit lokaler Profilberechnung, Positionsbewertung, pausierbaren Läufen, Vorschau und Wiederherstellung. Edge und MySQL 8 mit lokalen Daten geprüft. 1.080 Profile, davon 900 exakte Treffer und 180 gemeldete Konflikte. Achtjährige Verlaufstests und 400 Laborpartien mit Vergleichskadern ausgeführt. Matchwerte hängen vom Attributprofil ab. Abnahme mit repräsentativen Kadern auf TestWS offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.5","to":"2026.12.6"},"balancing":{"from":"Feste Ersatzwerte nach Mannschaftsart","to":"Globale Spielerstärken von 1 bis 100 und saisonbezogene Wettbewerbsprofile mit Vorschau und Freigabe. 39.600 Kombinationen geprüft, 38.646 exakte Treffer und 954 gemeldete Konflikte ab Stärke 90. Alle geprüften Profile im Bereich 1 bis 15 trafen die Zielstärke. Sechs Verteilungen mit je 5.000 Spielern, zwei achtjährige Positionsverläufe und 48 Match-Laborpartien geprüft. Lokale Edge/MySQL-Abnahme für Wettbewerbsprofile, Jugendzuordnung und Schutz von Bestandsstärken. Reale Auswärtsimporte und TestWS-Abnahme offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.6","to":"2026.12.7"},"attribute":{"from":"Mehrere Generator-Modi mit manueller Vorschau und Freigabe","to":"Vereinsauswahl mit automatischer Kaderzuordnung, Bestätigung, fortsetzbarem Fortschritt und Wiederherstellung. Vereins- und Einzelspielerimporte erzeugen Attribute automatisch. MySQL-Fehler 1054 im bisherigen Generator mit fehlender optionaler Ligastufe reproduziert. Edge mit gespeicherten Kaderquellen, Verbindungsabbruch und Wiederherstellung geprüft. Job Runner hat 240 Spieler in 20 Abschnitten verarbeitet. TestWS-Abnahme offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.7","to":"2026.12.8"},"attribute":{"from":"Attributspitzen durch Generierung und zusätzliche Profilgewichtung","to":"Gemeinsame Positionsbewertung angepasst. Spielerprofile zeigen gespeicherte Werte einmalig. Spielstile, Alterskurven und Torwartfähigkeiten prägen das Attributprofil. 39.600 Kombinationen ergaben 39.004 exakte Zielwerte und 596 ausgewiesene Konflikte. In 8.064 Vergleichsprofilen sank die Anzahl von Einzelwerten 100 von 15.559 auf 48. 48 Laborpartien und achtjährige Laufbahnen geprüft. Live-Fitnessdaten und repräsentatives Match-Balancing offen."},"nachimport":{"from":"Importmodi und Attributübernahme für bestehende Vereine","to":"Ein Ablauf für Stärke und Potenzial, mit automatischem Referenzschutz im Spielbetrieb. Edge und MySQL 8 mit lokalen Kaderquellen geprüft. Oberhausens reale Regionalliga-Referenz bleibt bei RMD-Ligazuweisung und Aufstieg erhalten."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.8","to":"2026.12.9"},"attribute":{"from":"Taktische Rollen und gewichtet zufällige Spielstile wirkten auf die Generierung","to":"Bestehende Spielstile gestalten individuelle Profile und werden durch globale Fähigkeiten und eigenständige Positionsattribute belegt. Taktische Rollen steuern Spielentscheidungen. Die Vereinsneugenerierung schützt manuelle oder unklare Spielstile und behält individuelle Stärke und Potenzial bei. Lokale Abnahme erfolgt, TestWS und repräsentatives Match-Balancing offen."}}},
      {"at":"2026-12-09","actor":"Projektstand","changes":{"version":{"from":"2026.12.9","to":"2026.12.10"},"attributgenerator":{"from":"Spielstilbasierte Profile","to":"Tempo individueller, zusammenhängende Pass- und Ballverarbeitungswerte abgestimmt und Pressingresistenz bei Technik und Dribbling eingeordnet."},"werkzeuge":{"from":"Kaderwerkzeuge ohne Export und Zustandskorrektur","to":"CSV für die Vereinsfamilie und bestätigte Sammelaktionen für Zustand und aktive Verletzungen."}}},
      {"at":"2026-12-10","actor":"Projektstand","changes":{"version":{"from":"2026.12.10","to":"2026.12.11"},"attributgenerator":{"from":"Feste Abzüge für positionsferne Fähigkeiten","to":"Der Abzug skaliert mit der Ausgangsstärke, um Häufungen auf dem Minimalwert zu vermeiden. Die Positionswertung und geschützte Werte bleiben erhalten."},"einsatzrolle":{"from":"Veraltete Spaltennamen führten zu scheinbar fehlenden Pflichtspielen","to":"Heim- und Gastverein korrekt zugeordnet. Kaderexport zeigt die ausgewertete Pflichtspielzahl; Datenfehler werden von zu wenigen Pflichtspielen unterschieden."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.11","to":"2026.12.12"},"player_rating":{"from":"Wettbewerbsprofile mit Orientierung an vorhandenen RMD-Daten","to":"Versionierte externe Vereinszuordnungen und Ligakoeffizienten 2026/27, nachvollziehbare Bewertungsvorschau und erweiterter Kaderexport"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.12","to":"2026.12.13"},"decimal_strength":{"from":"Dezimale Vorschauwerte mit ganzzahligen Basisstärken im Spielbetrieb","to":"Vierstellige Stärkespeicherung, dezimale Attributziele, Positions- und Matchday-Stärken sowie angebundener Erstimport, Anzeige und CSV"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.13","to":"2026.12.14"},"player_rating_31":{"from":"FMInside-Quellen und lesende LQI-Voransicht","to":"Profilergänzung und Namenssuche, Vorschau und reversible Profikader-Neubewertung in Abschnitten, erste Balancingkorrektur für große Qualitätsunterschiede. Lokaler Teststand"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.14","to":"2026.12.15"},"decimal_migration":{"from":"MariaDB meldet ungültigen Standardwert bei nullable Stärkespalten","to":"MariaDB-Standardwert NULL wird korrekt übernommen. Erneuter Lauf auf MariaDB 11.8.10 und Regression auf MySQL 8.0.44 lokal geprüft."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.15","to":"2026.12.16"},"player_rating_correction":{"from":"Profilwerte teils unformatiert; FMInside-Nachimport speichert Referenzdaten; Bestandsprüfung je Profiverein","to":"Dezimale Profil- und Kaderanzeige, berechnete und übernehmbare Nachimportvorschau, Gruppenfreigabe mit Vereinsfamilie und weitere Balancingtests"}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.16","to":"2026.12.17"},"player_rating_correction":{"from":"Quelldaten im Bestandsimport unvollständig; rohe Kaderdurchschnitte in einzelnen Ansichten","to":"Datierter externer Marktwert für Bestandskader, personenbezogene reale Ligareferenz, nachvollziehbare Korrekturfaktoren und einheitlich gerenderte Kaderwerte. Ingame-Balancing ausstehend."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.17","to":"2026.12.18"},"player_rating_311":{"from":"Bestehende Marktwerte benötigen neu erfasste Quellenmetadaten und die Stichprobe setzt moderne FMInside-Snapshots voraus.","to":"Bestandsbewertung mit belegten Altimporten oder explizit freigegebenen RMD-Werten, eindeutige gespeicherte FMInside-Quellen in der Profistichprobe und tatsächliche Bewertungsgewichte in der Vorschau."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.18","to":"2026.12.19"},"potential_rating":{"from":"Ligamedian konnte FMInside-Werte zusätzlich verschieben und das ursprüngliche FMInside-Karrierepotenzial wurde direkt übernommen.","to":"Normierte verfügbare Gewichte, FMInside-Anker, Vergleich von belegten Marktwerten nach Altersgruppe und Position, versioniertes RMD-Ausgangspotenzial aus tatsächlicher Attributstärke und vorausgewählte FMInside-Formularfelder."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.19","to":"2026.12.20"},"fminside_archiv":{"from":"Vereinslinks und verarbeitete Spielerwerte","to":"Validiertes Kader-HTML je Kaderbereich, Wiederverarbeitung aus dem Archiv, Nachweise für Namensvarianten und Marktwert-Vergleichsvorschau."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.20","to":"2026.12.21"},"vereinsimport":{"from":"Importvorschau in der Anmeldung gespeichert","to":"Temporärer Importentwurf separat gespeichert und bei Übernahme verbraucht. Spieler ohne Treffer im Bestand separat ausgewiesen."},"marktwert":{"from":"FMInside-Anker in der Marktwertwertung mit separater Vorschaukurve","to":"Eigenständige logarithmische Marktwertbewertung für Neugenerierung und Bestandskader mit 60/25/15 bei vollständigen Quellen. Gruppenvergleich vor Freigabe."}}},
      {"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"2026.12.21","to":"2026.12.22"},"ausgangsbewertung":{"from":"Saisonmarker konnten jede Bestandsbewertung blockieren","to":"Entwicklungsschutz anhand belegter Änderungen, gesondert freizugebende administrative Neufestlegung mit Erhalt der Entwicklungshistorie und globale Bestandsprüfung."},"ligareferenzen":{"from":"Fest mitgelieferter Saisonkatalog","to":"Ergänzbare Wettbewerbe und Vereinsbelege, sichtbare Widersprüche und fehlende LQI. Verifizierte Saisonbelege für Willem II und die Ekstraklasa ergänzt."}}}
    ]
  },
  "installation-audit": {
    "title": "Installations- und Bewertungsprüfung",
    "category": "Administration",
    "description": "Der Installer führt die registrierten Migrationen automatisch aus und ergänzt Modulstandards. Die Systemdiagnose prüft MariaDB, Teile des Kernschemas, Modulstandards und die verfügbaren Migrations- und Jobdateien. Der Startseitenstandard und die Ersatzbewertung von importierten Jugendspielern wurden korrigiert.",
    "status": "partial",
    "version": "2026.12.18",
    "position": 39,
    "public": false,
    "updated": "2026-12-18",
    "priority": "high",
    "next": "Serverdaten und individuelle Einstellungen vergleichen, vollständige Jugend- und Profikader auswerten, weitere Generatoren und Migrationen auf den Zielservern abnehmen.",
    "tests": "Neuinstallation und Updates auf MariaDB 11.8.10 lokal mit Original-Wizard, 274 registrierten Migrationen, öffentlicher und interner Startseite, AdminCenter und Testwelt-Sperre geprüft. Wiederholung, Erhalt von Inhalten und Layoutoptionen sowie Nachwuchs-Ersatzparameter an Testfällen geprüft. Edge-Navigation bei sechs Fensterbreiten geprüft."
  },
  "admin-match-overview": {
    "title": "Administrative Spielübersichten",
    "category": "Administration & Daten",
    "description": "Gemeinsame Filter und Ansichten auf den bestehenden Verwaltungsrouten für Profis, Reserve und Jugend. Serverseitige Pagination, Saison- und Wettbewerbsfacetten, gespeicherte Filter, CSV-Export, Status und Diagnosen.",
    "status": "integrated",
    "version": "1.0.1",
    "position": 191,
    "public": false,
    "updated": "2026-12-21",
    "priority": "high",
    "tests": "MariaDB 11.8.10 und Edge mit isolierten Daten. Vergangene Ligaspiele und Freundschaftsspiele, Rückkehr zur regulären Spielweltzeit nach abgeschlossenem Testlauf, Ligen und Vereine ohne angesetzte Spiele, Öffnen der Vereinsliste ohne Eingabe sowie Jugendfilter bei leerem Zeitraum geprüft. In Version 1.0 wurden Datumsbereiche, Saison, Nation, Liga, Runde, Pokal, internationale Spiele, Reserve, Jugend, Status, Vereine, Tabellen- und Gruppenansicht, gespeicherte Filter, serverseitiger Export und Seitennavigation geprüft.",
    "next": "STRATO-Abnahme mit vorhandenen Saisonarchiven, allen Rollen und großen Datenmengen. Abnahme eines vollständigen internationalen Mehrsaisonlaufs bleibt im Test Season Center offen.",
    "history": [
      {"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"1.0","to":"1.0.1"},"filter":{"to":"Vergangene Spiele als Schnellfilter sowie Vereins-, Liga- und Spielartauswahl aus Stammdaten auch ohne Treffer."}}},
      {
        "at": "2026-12-21",
        "actor": "Codex",
        "changes": {
          "status": {
            "from": null,
            "to": "integrated"
          }
        }
      }
    ]
  },
  "admincenter": {
    "homepage": {"public_highlight":true,"title":"Admin-Panel überarbeitet","group":"complete","date":"2026-12-13","position":2,"summary":"Klarere Navigation, übersichtlichere Tabellen und einfachere Bedienung in mehreren Verwaltungsbereichen."},
    "title": "AdminCenter 4.0, Migrationen & Jobs",
    "category": "Administration & Daten",
    "description": "Erster Ausbaustand des AdminCenters 4.0 mit Royal-Matchday-Logo, Leitstelle im Stadium-Design, dreistufiger Navigation und Einstieg zur manuellen Jugendspielansetzung. Die Leitstelle zeigt vorhandene Verwaltungsvorgänge, heutige Spiele, Jobstatus, Tickets und Aktivitäten. Modulbeschreibungen stehen bei verfügbaren Texten als aufklappbare Hilfe bereit.",
    "status": "integrated",
    "version": "4.0.5",
    "position": 190,
    "public": false,
    "updated": "2026-12-22",
    "priority": "normal",
    "next": "Fachliche Abnahme aller individuellen Masken und Schreibvorgänge je Rolle. Kontextbezogene Änderungshistorie pro Datensatz, vollständige Audit-Abnahme, spielweltspezifische Datensatzsuche und vollständige Harmonisierung individueller Listen und Einstellungen weiterführen. Auf STRATO und echten iOS- und Android-Geräten Header, Suche und Navigation abnehmen. Bestehende Laufzeitschema-Migration für den KI-Liveticker prüfen und Generierung mit autorisiertem Anbieterzugang testen. Offene Rechte-, Import-, Job- und Wiederanlaufprüfungen aus 3.0 fortführen. In der lokalen MySQL-Kopie blockieren inkompatible oder fehlende Spalten die Abnahme von Liveticker-Texten, Premiumzahlungen, Sanktionen, Simulationstest, Spielerstärkenprüfung, Transferverhandlungen und Vereinsgenerator. Mit vollständigem STRATO-Datenstand erneut prüfen. Interaktive Zustände, Fokus und Kontraste bei Spezialmasken weiter abnehmen.",
    "tests": "4.0.5: Vorlagen-Cache und Konfigurations-Neuaufbau als getrennte Aktionen. Vorlagen wechseln ohne rekursives Löschen im Webrequest und ohne globalen PHP-Cache-Reset. Konfigurationsdateien werden gepuffert geschrieben und einzeln für OPcache invalidiert. Die HTTP-Prüfung mit 4.000 alten Vorlagendateien bestätigte den Wechsel in 356 Millisekunden, CSRF, sofortige Rückmeldung bei belegter Konfigurationssperre, anschließenden Neuaufbau und die spätere Bereinigung unter Erhalt der aktiven Generation. Warme Ladezeit auf STRATO bleibt nach Installation zu prüfen. MySQL 8.0 und Edge lokal. Modulregister mit 209 Routen, 206 regulären Modulen und 0 Hinweisen. Alle 12 Bereichsseiten, 10 Zentralen und 39 Tab-Routen geprüft. Suche, Favoriten, Scrollposition, Rollenprüfung, Jugend-Scout-Import und CSRF-Abweisung geprüft. Anzeige bei 1440, 768, 390 und 320 Pixeln geprüft. STRATO und physische Mobilgeräte offen. Designprüfung: Aufruf aller 206 regulären Routen. Auf den 199 darstellbaren Einstiegsseiten ergab der automatisierte Check bei 390 Pixeln keine Seitenüberläufe oder Textkontrastbefunde in den gemessenen Elementen. Mobile Datensatzlisten, Filter, CSV, Formular-Tabs und Entwurfswerte im Browser geprüft. Vereinsliste bei 320, 375, 390, 430, 768, 1024, 1440 und 1920 Pixeln geprüft. Vollständige WCAG- und Funktionsabnahme ausstehend. Smart Filters in den bestehenden Spieler- und Vereinslisten ergänzt. MySQL 8.0.44 und MariaDB 11.8.10 prüfen serverseitige Kombinationen und Reserve-Leerzustand der Abfrage. Edge prüft abhängige Auswahlfelder und Vereinssuche separat. Vollständige Filtermatrix, reale Wechsel, gespeicherte Profile unter STRATO und Lastprüfung bleiben offen.",
    "history": [
      {"at":"2026-12-22","actor":"Codex","changes":{"version":{"from":"4.0.4","to":"4.0.5"},"cache":{"from":"Gemeinsamer Neuaufbau von Konfiguration und Vorlagen mit PHP-Cache-Reset","to":"Schneller Wechsel des Vorlagen-Caches und separater Konfigurationsaufbau"}}},
      {"at":"2026-11-28","actor":"Projektstand","changes":{"title":{"from":"AdminCenter, Migrationen & Jobs","to":"AdminCenter 3.0, Migrationen & Jobs"},"version":{"from":"","to":"3.0"},"description":{"from":"Das AdminCenter bündelt Einstellungen, Datenpflege, Migrationen und geplante Jobs.","to":"Zwölf Verwaltungsbereiche, zentrales Modulregister und gemeinsamer AdminCenter-Rahmen mit überarbeiteten Referenzseiten."}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"version":{"from":"3.0","to":"3.1"},"description":{"from":"Bereichsübersichten und gemeinsames Modulregister im AdminCenter 3.0.","to":"Dreistufige Navigation, 74 Fachbereiche, 10 Zentralen und mobile Suchansicht."}}},
      {"at":"2026-11-29","actor":"Projektstand","changes":{"description":{"from":"Dreistufige Navigation und mobile Suche.","to":"Dreistufige Navigation, gemeinsame Designpalette, helle Formulare und mobile Datensatzlisten."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"3.1","to":"4.0 (Grundausbau)"},"umfang":{"from":"Dashboard und dreistufige Navigation","to":"Leitstelle, aktuelles Logo, erweiterte Navigation, Einstieg zur Jugendspielansetzung und erste Modulhilfe"},"prüfung":{"from":"3.1-Abnahme","to":"4.0 lokal mit Testdaten geprüft: Modulzuordnung, Zentralen, Rollenfilter für Jugendspiele, Logo und Leitstelle in Edge bei 320, 390, 768 und 1440 Pixeln. Anmeldung, echte Daten, Speichern von Jugendspielen und Zielsystem-Abnahme stehen aus."},"offen":{"from":"Vollständige Fachabnahme","to":"Weitere Ausbaustufen gemäß Gesamtkonzept: Aufgaben, Notizen und Kalender, Job- und Datenqualität, Importintegration, Akten, Wirtschaft, Publishing und isolierte Simulation. Saisonzentrale nach separater Scheduler-ZIP, Rechte und Support gemäß späterer Abstimmung."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"4.0 (Grundausbau)","to":"4.0.1"},"umfang":{"from":"Modulbeschreibungen und Tagesübersicht","to":"Pflegbare Modulhilfe, Monatskalender, datensatzbezogene Admin-Notizen und zusätzliche Datenqualitätsprüfungen"}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"4.0.1","to":"4.0.2"},"umfang":{"from":"Rollenmaske und Diagnosen","to":"Benutzerbearbeitung mit Rollen, Notizen und Testsimulation im Schnellzugriff. Migrationsergebnis einmalig und Aktionen nur bei offenem Status."},"prüfung":{"from":"Simulationstest bei optionalen fehlenden Spalten nicht vollständig darstellbar","to":"Benutzerbearbeitung, Navigation, Notizen inklusive Papierkorb, Migrationsstatus und Referenzbericht lokal mit MySQL 8.0.46 geprüft."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"4.0.2","to":"4.0.4"},"umfang":{"from":"Spielbetriebsdiagnose und Referenzbericht","to":"Eigenes Simulation Lab mit echten isolierten Partien, Verlaufsdiagramm und Fachprüfungen"}}},
      {"at":"2026-12-13","actor":"Codex","changes":{"umfang":{"from":"Individuelle Textfilter und allgemeine Systemdiagnose","to":"Abhängige Auswahlfelder, benannte Filterprofile und Plattformdiagnose der aktiven AdminCenter-Verbindung"}}}
    ]
  },
  "finanzvorschau": {
    "title": "Finanzplanung und Saisonprognose",
    "category": "Finanzen & Vereinsmanagement",
    "description": "Plane Einnahmen und Ausgaben bis zum Saisonende. Der Finanzplaner vergleicht Szenarien und zeigt die Auswirkungen geplanter Transfers, Gehälter und Erlöse.",
    "status": "partial",
    "version": "",
    "position": 220,
    "public": true,
    "updated": "2026-12-03",
    "priority": "normal",
    "next": "Eine eigenständige rollierende Mehrjahresprognose ist anhand des vorhandenen Planers nicht belegt.",
    "tests": "Finanzplaner, Szenarien und Liquiditätsvorschau in der bestehenden Finanzzentrale abgeglichen.",
    "history": [
      {
        "at": "2026-12-03",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "partial"
          }
        }
      }
    ]
  },
  "scouting-ausbau": {
    "title": "Internationales Scoutingnetz",
    "category": "Kader & Spielerentwicklung",
    "description": "Erweiterte Länderabdeckung und ausführlichere Berichte sollen die Suche nach Talenten vertiefen.",
    "status": "planned",
    "version": "",
    "position": 230,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal"
  },
  "rmd-community-awards": {
    "release": "draft",
    "public_title": "Liga Awards und Award-Abstimmungen",
    "public_summary": "Saison-Auszeichnungen der Ligen und Abstimmungen für stimmberechtigte Manager.",
    "title": "Community-Awards und Awards Center",
    "category": "Medien & Community",
    "description": "Award-Zentrale mit Liga- und internationalen Auszeichnungen, Golden Night und Hall of Fame. Der saisonweise eingefrorene Award-Katalog bewertet tatsächliche Einsatzpositionen anhand positionsbezogener Messwerte. Aktivierte Ligen nutzen Top-3-Wahlen. Die Golden Night verwendet den Katalog für Nominierungen, Jurywahl und automatische Entscheidungen. fmTV inszeniert die Golden Night und die League Awards mit eigenen Bühnen, animierten Siegerenthüllungen und einer positionsweisen Vorstellung der Saisonelf. Die Liga-Top-3-Wahl und die Admin-Vorschau verwenden helle Kandidatenkarten, gespeicherte Saisonwerte und einen interaktiven Stimmzettel mit Bestätigung. Das gemeinsame Portal verbindet Awards Center, Liga Awards, The Golden Night, Ranglisten, Jury, Mannschaften der Saison, Hall of Fame, Rekorde und fmTV-Archiv.",
    "status": "integrated",
    "version": "3.0.0 (Awards Experience 2.0)",
    "position": 239,
    "public": false,
    "updated": "2026-12-03",
    "priority": "high",
    "next": "STRATO: Oberfläche, Release-Zeitpunkte und direkte fmTV-Wiederholung im authentifizierten TestWS abnehmen. Vollständigen Saisonzyklus mit aktivierten Awards im Hosting prüfen. Historische Marktwerte, Positionsranglisten und Einzelstimmen fehlen für ältere Vergaben ohne entsprechenden Snapshot. Neue Positionsranglisten und Marktwerte werden ab der nächsten regulären Berechnung gespeichert. Liga-Managerstimmen bleiben ohne vorher ausdrücklich aktivierte Freigabe aggregiert. Fehlende ältere Historie und unterschiedliche Bewertungsregeln bei der Rekorddarstellung berücksichtigen. Zusätzliche Vergleichsmesswerte aus der Match-Engine weiter ausbauen und die Benachrichtigungskette im Hosting abnehmen.",
    "tests": "MySQL 8.0.46: Migration, Saisonwerte über Vereinswechsel, Conference-League-Finale als Sperre, Umschalten mit Aussetzen und Fortsetzen der Sendung, persistierte Reporter-Stimmzettel, Elf ohne doppelte Spieler, verzögerte Preisverleihung und einmaliges Hall-of-Fame-Archiv geprüft. Award-Zentrale und Jury-Details in Edge bei 320, 390, 768 und 1440 Pixeln geprüft. Das neue Hall-of-Fame-Galeriebild und die Verlinkung zum Archiv wurden bei den gleichen Breiten im gerenderten Twig-Block geprüft. Der gespeicherte erste Tabellenplatz hat Vorrang. Eine Liga ohne gewertete Spiele erhält keinen Meister. Veröffentlichte Ergebnisse und Archivdaten wurden beim Test nicht verändert. Version 2.2 lokal mit MySQL 8.0.46 geprüft: Trainerwahl mit gültiger Stimme, abgewiesene Selbstwahl, Transferwahl ohne Gewinner bei fehlenden Stimmen, einmaliger Wahlabschluss, wiederholbare Migration und begrenzter Fanimpuls pro Verein und Saison. Startseiten-Prognose und Archivlink sowie Meisterehrung, Liga-Assets und Pokalauslosung in Edge bei 390 und 1.440 Pixeln geprüft. Version 2.3 lokal mit MySQL 8.0.46 geprüft. Torwart gewinnt Ballon d’Or, Innenverteidiger gewinnt Liga-Wertung, abweichende Einsatzposition, U21-Grenze, fehlende Statistik und Kurzzeiteinsatz geprüft. Eindeutige Startelf und Bank, unveränderliche Saisonregeln und wiederholbare Migration geprüft. Top-3-Wahl mit kleiner Liga, ohne Manager, ohne Jury, Selbstwahl, konkretem Torereignis, fmTV-Sperrzeit und einmaliger Historienfortschreibung geprüft. Admin-Vorschau, Positionsmatrix und Stimmzettel in Edge bei 390 und 1.440 Pixeln geprüft. Version 2.4 mit MySQL 8.0.46: Live-Sperre mit zwei Zuschauern, Vereinsdarstellung eines alten Meister-Eintrags und unveränderte Produktivtabellen im Teststudio. Edge bei 1.440 × 900, 390 × 840 und 844 × 390: beide Produktionen, lokale MP4-Wiedergabe, Pokal, Ballon-d’Or-Finalisten und Sieger, Aufbau aller elf Plätze, Meister als Verein, Kino und Vollbild sowie Bedienung von Ton, Lautstärke und Datensparmodus. Öffentliche Programmübersicht ohne Gewinnerdaten vor der Enthüllung, Replay-Kapitelsprung und ausgeblendete Teststeuerung geprüft. Version 2.4.1: Lokale MySQL-Prüfung für den ausdrücklich markierten Beispielmeister aus der ausgewählten Liga bei fehlendem Tabellenstand und unveränderte Archive. Edge bei 1.440 × 900, 390 × 840 und 844 × 390: LED-Wand in beiden Produktionen, sechs Fünferseiten, geladene Siegerporträts, fester Pokalsockel, Musik bei Start, Pause, Fortsetzen und Stummschalten, sichtbarer Rechtsverteidiger bei Einzelvorstellung sowie 16:9-Vollbild. Öffentlicher Live- und Replay-Player erneut geprüft. Version 2.4.2: Edge bei 1.440 × 900, 390 × 840 und 844 × 390 mit umbrechender Programmliste, vollständigen Porträts, gleich hohen Beschriftungen, einheitlicher Trophäengröße, Liga-Absender und Vollbild. Lokale MySQL-Migration, Wiederholung, Foto-Liste erst nach Freigabe der Liga-Nominierungen, Fotofrist, Upload vom Dateisystem, abgewiesenes ungültiges Bild, Ersetzen und Bildabruf sowie Gewinner-Sperre im Livebetrieb geprüft. Version 2.4.3: Eröffnung mit der offiziellen Golden-Night-Wortbildmarke in Edge auf Desktop, im Desktop-Vollbild und in mobiler Breite geprüft. Anschließende Pokalvorstellung und Liga-Eröffnung ebenfalls geprüft. Version 2.5: Edge bei 1.440 × 900, 390 × 840 und 844 × 390 mit Vereins- und Länderzeilen, Flaggen, Rangliste, symmetrischen Bühnenrändern, gestaffelter Ballon-d’Or-Enthüllung und einzeiliger Meistergrafik mit Saison. Gleichzeitige Musik und Applaus sowie automatische öffentliche Nominierungsseiten geprüft. MySQL-Prüfungen für Produktion, Teststudio, Gewinnerzeitpunkt und Portrait-Upload-Datenbank wiederholt. Version 2.6: Edge bei 1.440 × 900, 390 × 840 und 844 × 390 mit Golden-Night-Countdown, automatisch wechselnden Trophäenseiten, gelieferten Flaggen und Ersatzgrafik für fehlende Länder. Applaus in Enthüllung und Analyse, Audio-Schleife, Pause, Fortsetzen und Stummschalten bei gleichzeitiger Musik geprüft. Öffentlicher Countdown und Vorschau mit Trophäentiteln aus MySQL und ohne Siegerdaten geprüft. Version 2.7: Acht Gala-Läufe je Datenquelle auf lokalem MySQL mit wechselnden Gewinnern und Aufstellungen geprüft. Edge bei 1.440 × 900 und 390 × 840 mit Teststimmzettel, Einzelstimme, Filtern, kommenden und abgeschlossenen Awards, Gala-Archiv, Weltelf und Profil-Auszeichnungen. Fehlende Berechtigung und Demo-Admin zurückgewiesen. Prüfsummen von Wahl-, Ergebnis-, Gala- und fmTV-Tabellen nach den Tests unverändert. Öffentlichen fmTV-Player erneut geprüft. Version 2.8: Nominierungsseiten in Edge bei 1.440 × 900, 390 × 840 und 844 × 390 einschließlich manueller Seitenwechsel bei pausierter Wiedergabe geprüft. Trophäe und Bewertungskriterien auf Desktop und Mobilformat sichtbar. Neue Übersicht mit Gala-Re-Live, angekündigter Auslosung und Archivlink geprüft. Award-Foto-Upload mit ungültiger Formularbestätigung, erfolgreicher WebP-Speicherung, abgelehntem Bild, Ersatz und Rückkehr zur gefilterten Suche geprüft. Bei 27 Auszeichnungen der lokal neu aufgebauten offiziellen Programme stimmen alle Enthüllungszeitpunkte mit den gespeicherten Ereignissen überein. Version 2.8.1: Fehler B50A5206 mit dem registrierten Direkttransferblock lokal reproduziert. Das Beispielspielerprofil mit echtem Twig-Layout rendert danach mit Award-Trophäen, ohne produktive Spielerblöcke. Vorschau auf Desktop und Mobilformat erneut geprüft. Version 2.9.0: Lokale Admin-Vorschau in Edge bei 320, 390, 768 und 1.440 Pixeln mit Auswahl, Umreihen, Entfernen, Bestätigung und gespeicherten Platzierungen geprüft. Doppelte, lückenhafte, fremde, eigene und zu kurze Stimmzettel abgewiesen. Verkürzte Wahl mit zwei Nominierungen, Jurywahl ohne Manager und Ergebnisse vor der Enthüllung geprüft. MySQL 8.0.46 mit offizieller Top-3-Wahl, gespeichertem Stimmzettel und echten Snapshot-Statistiken im Twig-Rendering geprüft. Bestehende Jury-, Alters-, Positions-, Gala- und Replay-Prüfungen lokal erfolgreich. STRATO-TestWS-Abnahme für 2.9.0 offen. Version 3.0.0 lokal geprüft: kompatibles Twig-Rendering der Admin-Vorschau in Edge bei 320, 390 und 1.440 Pixeln, Torwart- und Kopa-Beispiele, 30 Ballon-d’Or-Nominierungen und Rangplätze, sechs vollständige Juryzettel mit 402 Punkten, Länder- und Kandidatenfilter, ausstehende Enthüllung über direkte Ergebnis- und Jury-URLs, Weltelf, Gala-Filter, Liga- und Hall-of-Fame-Ansichten. MySQL 8.0.46: reale Ranglisten und Jury-Punktesummen, Records-Abfragen, Freigabe, Bereitschaft und Kalender der Galas, Archivierung, Jury-Fallback ohne Manager, namentliche Managerstimmen nur mit eingefrorener Freigabe, standardmäßig anonym, einmalige Bestätigung der Stimmabgabe. STRATO-TestWS und vollständige Saisonabnahme offen.",
    "history": [
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.0 (Grundausbau)","to":"1.1"},"umfang":{"from":"Manuell nominierte Abstimmungen","to":"Statistische Nominierungsvorschläge, änderbare Entwurfstermine und automatische Nachrichten"}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.1","to":"1.2"},"umfang":{"from":"Auswertung und Benachrichtigung zum Veröffentlichungstermin","to":"Festgeschriebenes Ergebnis, Hall-of-Fame-Verknüpfung, saisonbezogene Vereinsprämie und Nominierungen der zuständigen Ligaleitung. Konstruktor auf die originale Websoccer-Schnittstelle korrigiert und Migrationen direkt im AdminCenter ausführbar."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.2","to":"1.3"},"umfang":{"from":"Freigegebene Community-Abstimmung","to":"Liga-Automatik mit Prüffrist, Wahlberechtigungs- und Juryprotokoll, konfigurierbarer Wahlbeteiligung und Golden Night pro Liga."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"umfang":{"from":"Liga-Hybridwahlen und fmTV-Enthüllung","to":"Award-Zentrale, globale Top-10-Jurystimmzettel, Liga- und Weltelf, Conference-League-Definitionen und geschütztes Gala-Archiv."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"umfang":{"from":"Jurywertung im Gala-Archiv","to":"Veröffentlichte Platzierungen im Spielerprofil, redaktionelle Prognose im fmPad, Live-Hinweis für angemeldete Interessenten und befristete Prestigeeffekte."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.1","to":"2.1.1"},"umfang":{"from":"Gala-Bühnenbild im Kopf der Award-Zentrale","to":"Eigenes Hall-of-Fame-Galeriebild im Kopf der Award-Zentrale."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.1.1","to":"2.1.2"},"umfang":{"from":"Meisterberechnung mit abweichenden Tabellenkriterien","to":"Übernahme des gespeicherten Platzes eins und Rangfolge des Saisonabschlusses."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.1.2","to":"2.2"},"umfang":{"from":"Liga-Hybridwahlen und Prognose in der Award-Zentrale","to":"Community-Vergabe für neue Trainer- und Transferwahlen, Startseiten-Prognose, optionale Fanwirkung und delegierte Terminverwaltung."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.2","to":"2.3"},"umfang":{"from":"Bestehende Award-Regeln und Einzelstimmen","to":"Versionierter Award-Katalog, Positionsmatrizen, Top-3-Stimmzettel, Torereignisse und erweiterte Gala-Ranglisten."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.3","to":"2.4"},"umfang":{"from":"Award-Studio mit bestehender Bühnenansicht","to":"Zwei Bühnenproduktionen mit lokalem H.264-Material und animierter Lichtregie, Ballon-d’Or-Dramaturgie, Einzelvorstellung der Elf, öffentlichem Übertragungsplayer und erweitertem isoliertem Teststudio."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.4","to":"2.4.1"},"umfang":{"from":"Bühneninszenierung der Ceremony Engine 2.0","to":"Feste LED-Wand im Publikumstotalenbild, fünf Nominierte je Seite, Pokalsockel rechts, separate Musikspuren, freier Blick auf alle Positionen und Beispielmeister für Ligen ohne Tabellenstand im Teststudio."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.4.1","to":"2.4.2"},"umfang":{"from":"LED-Wand, gemeinsamer Pokalsockel und Profilporträts","to":"Golden-Night-Trophäe auf dem Bühnenpodest, Liga-Trophäen auf der LED-Wand, einheitliche Porträtkarten, lesbares Programm und wiederverwendbare Award-Fotos mit spoilerfreier Vorbereitung im AdminCenter."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.4.2","to":"2.4.3"},"umfang":{"from":"Einzelner Projektschriftzug, Projektlogo und Sendungstitel in der Golden-Night-Eröffnung","to":"Offizielle Golden-Night-Wortbildmarke als zentrales Motiv der Eröffnung."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.4.3","to":"2.5"},"umfang":{"from":"LED-Nominierungen und reguläre Siegerenthüllung","to":"Verein und Nationalität mit Logos, lesbare Rangliste, seitliche Bühnenbeleuchtung, automatische Seiten im Publikumsplayer, dreistufige Ballon-d’Or-Ankündigung und Applaus zur fortlaufenden Musik. Einmalige Meistervorstellung und einzeilige Vereinsenthüllung mit Saison."}}}
,
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.5","to":"2.6"},"umfang":{"from":"Separater Countdown mit Projektlogo, leere Kamerafahrt und synthetischer Applaus","to":"Offizielle Golden-Night-Wortbildmarke ab dem Countdown, Trophäenvorschau in Vergabereihenfolge, gelieferte Länderflaggen und Applausaufnahme während der sichtbaren Ehrung."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.6","to":"2.7"},"umfang":{"from":"Wiederholbare Gala-Tests mit gleicher automatischer Auswahl","to":"Wechselnde Kandidaten, Sieger und Aufstellungen für automatische Gala-Tests und Admin-Vorschau der regulären Award-, Hall-of-Fame- und Profil-Layouts mit ausgewiesenen Beispieldaten und Teststimmen im Sitzungsspeicher."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.7","to":"2.8"},"umfang":{"from":"Doppelte Titeltafeln, szenenabhängige Trophäen, Auslosungsübersicht und gemeinsamer Formularweg für Award-Fotos","to":"Bewertungskriterien aus dem Award-Regelwerk, durchgängige Trophäendarstellung pro Ehrung, sofort sichtbare Nominierungsseiten mit vorgeladenen Porträts, Übersicht für Galas und Auslosungen sowie eigener Upload mit Rückkehr zur gefilterten Suche."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.8","to":"2.8.1"},"umfang":{"from":"Demo-Spielerprofil wurde mit produktiven Spielerblöcken geladen","to":"Admin-Vorschau rendert Beispieldaten ohne produktive Aktionsblöcke."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.8.1","to":"2.9.0"},"umfang":{"from":"Liga-Stimmzettel mit drei Auswahllisten","to":"Gemeinsame Kandidatenkarten und interaktiver Stimmzettel für Liga-Top-3-Wahlen im Spiel und in der Admin-Vorschau."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.9.0","to":"3.0.0"},"umfang":{"from":"Liga-Top-3-Abstimmung","to":"Vernetzte Award-Ansichten mit gesichertem Ergebnisabruf, Jury- und Archivdaten, Liga- und Weltelf und differenziertem Admin-Status."}}}
    ]
  },
  "rmd-awards-center-ui-ux": {
    "homepage": {"public_highlight":true,"title":"The Golden Night & RMD League Awards","group":"complete","date":"2026-12-13","position":1,"summary":"Saisonpreise, Liga-Abstimmungen und die Gala in fmTV."},
    "release": "draft",
    "public_title": "RMD Awards und Hall of Fame",
    "public_summary": "Entdecke die Trophäen, wähle deine Favoriten bei offenen Liga-Abstimmungen und sieh dir veröffentlichte Ranglisten, Jury-Stimmzettel und frühere Gewinner an.",
    "title": "RMD Awards Center 2.2 – UI/UX & Frontend Integration",
    "category": "Medien & Community",
    "description": "Gemeinsamer RMD-Seitenrahmen über die gesamte verfügbare Breite mit einer linken Award-Navigation. Das Portal verwendet die vorhandenen Wahl-, Scheduler-, fmTV- und Historienmechanismen. Admin-Vorschau und Spielbetrieb verwenden dieselben Seitenvorlagen.",
    "status": "integrated",
    "version": "3.4.2",
    "position": 239.1,
    "public": false,
    "updated": "2026-12-04",
    "priority": "high",
    "next": "Visuelle und funktionale Abnahme aller zwölf Ansichten auf STRATO TestWS mit produktivem Theme, Originalporträts, Vereinswappen, vollständigen Galas und historischem Altbestand. Fehlende historische Einzelstimmen, Marktwerte und Positionsranglisten bleiben als fehlend erkennbar. Vollständigen Saisonzyklus einschließlich Benachrichtigungen auf dem Zielserver prüfen.",
    "tests": "01 Awards Center · Persönliche Kennzahlen, Gala-Einstiege und Navigation lokal geprüft.\n02 Award-Abstimmungen · Übersicht, Liga-Berechtigung, eigener Kandidat und gespeicherter Stimmzettel lokal geprüft.\n03 Liga Awards · Liga-Ansicht und Saisonbezug lokal geprüft. Originalmedien und vollständige Saisonbestände auf dem Zielserver prüfen.\n04 The Golden Night · Nominierte vor der Gala, freigegebenes Podium und Enthüllungsstatus lokal geprüft.\n05 Nominierungen · Filter, Vergleich, zwölf Karten je Seite und Leerzustand lokal geprüft.\n06 Ranglisten & Ergebnisse · Top 30, Suche über alle Einträge, Pagination, Rangnummern und Detailkarte lokal geprüft.\n07 Jury & Stimmen · Veröffentlichte Top-10-Stimmzettel, Länderauswahl, Kandidatenfilter und getrennte Stimmenarten integriert und lokal geprüft.\n08 Elf der Saison / Weltelf · Spielfeld, elf gespeicherte Spielerpositionen und gesperrte laufende Weltelf lokal geprüft. Historische Bilder und sämtliche Formationen auf Zielserver prüfen.\n09 Hall of Fame · Trophäen, Gewinnergalerie und gespeicherte historische Zuordnung lokal geprüft.\n10 Rekorde & Historie · Historische Bestmarken und Saisonchronik lokal geprüft. Auswertung historischer Altbestände auf Zielserver ausstehend.\n11 Gala- & Saisonarchiv · Filter und Veranstaltungsübergänge lokal geprüft. fmTV-Kapitelstart der Wiederholung und Sperre in der Live-Gala lokal getestet.\n12 Award-Detailseite · Veröffentlichte Ergebnisse, falscher Liga-/Geltungsbereich und gesperrte Details lokal geprüft.\nAlle zwölf Ansichten in Edge bei 320, 390, 768, 1.366, 1.600, 1.920 und 2.560 Pixeln ohne horizontalen Seitenüberlauf geprüft. MySQL 8.0.46 prüft bestehende Daten, Wahlregeln, 6.700 Punkte für 100 vollständige Journalistenstimmzettel und Veröffentlichung. Ergänzung 3.3.0: Trophäenkarten für Liga, Ergebnisse und Jury, automatische Auswahl freigegebener Ergebnisse, getrennte Manager- und Journalistenstimmen, bebilderte Formationen, Vereins- und Länderübersichten, eigene Rekord-Tabs und zweite abgeschlossene Vorschau-Saison. Der Abgleich der 29 Studio-Grafiken ergibt fünf globale Jury-Auszeichnungen, acht Liga-Abstimmungen, vierzehn automatische Wertungen und zwei Aufstellungen. Puskás und Cruyff sind mit dem vorhandenen Jury-Modus konfiguriert und in der isolierten Vorschau mit Stimmzetteln und korrekten Summen geprüft. Wertung und Veröffentlichungsrechte richten sich weiterhin nach dem je Saison gespeicherten Regelstand. Zielserver-Abnahme offen. 3.4.0: 29 Originaltrophäen bytegenau mit der Projektvorlage abgeglichen. In Edge bei 390 und 1.600 Pixeln Originalgrafiken, Abstimmungsübersicht, Dreierreihen, Ergebnisaktionen und Galerie geprüft. Alle zwölf Award-Ansichten bei 320 bis 2.560 Pixeln ohne horizontalen Seitenüberlauf geprüft. Bestehende Wahl- und Galatests in MySQL 8.0.46 erfolgreich. 3.4.1: Zwei getrennte Trophäen in globalen Awards, Liga Awards und Abstimmungszentrale bei 390 und 1.600 Pixeln geprüft. Managerwechsel auf Ergebnisseite, echte Spielersuche in MySQL und Profilvorschau mit beiden Auszeichnungsmodi lokal in Edge bei 320, 390 und 1.600 Pixeln mit Profil-Testdaten geprüft.",
    "history": [
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"","to":"3.1.0"},"umfang":{"from":"Verteilte Award-Ansichten der Engine und Gala-Verwaltung","to":"Verbundene zwölf Ansichten, eigenständige Nominierungs- und Award-Detailseiten, Abstimmungszentrale und geschützte Admin-Vorschau."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"3.1.0","to":"3.2.0"},"umfang":{"from":"Mehrere Navigationen und begrenzte Inhaltsbreite","to":"Gemeinsamer Seitenrahmen, tabellarische Ranglisten, Jury-Arbeitsbereich, überarbeitete Mannschaftsansicht und ligaabhängige Vorschau."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"3.2.0","to":"3.3.0"},"umfang":{"from":"Textauswahl und getrennte Liga-Ergebnisse","to":"Bebilderte Auswahl, gemeinsame Ranglisten und Juryansichten, Wappen und Flaggen auf der Aufstellung sowie historische Rekordbereiche."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"3.3.0","to":"3.4.0"},"umfang":{"from":"Studiotrophäen in Award-Karten und vereinzelte Textlinks","to":"Originalgrafiken und ligaeigene Meisterpokale, sichtbare Aktionen, Dreierreihen und ergänzte Hall-of-Fame-Trophäen."}}},
      {"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"3.4.0","to":"3.4.1"},"umfang":{"from":"Gemeinsam zugeordnete Trophäengrafik","to":"Globaler Puskás-Preis mit goldener Torrahmen-Trophäe. Tor der Saison führt die silberne Liga-Trophäe separat."}}},
      {"at":"2026-12-04","actor":"Projektstand","changes":{"version":{"from":"3.4.1","to":"3.4.2"}}}
    ]
  },
  "rmd-teamcenter": {
    "title": "TeamCenter und interne Arbeitsplätze",
    "category": "Administration & Daten",
    "description": "Persönlicher Arbeitsplatz mit Rollen, gezielter Fallzuweisung, Saisonaufgaben und Liga-Award-Prüfung. Ligaleiter reichen Spielberichte ein und nutzen den Interviewablauf. Verfahrensbeteiligte können Einspruch einlegen. Ligadirektoren geben Gala-Termine für ihre zugewiesenen Ligen frei oder verschieben sie innerhalb der Saisonplanung.",
    "status": "integrated",
    "version": "1.6",
    "position": 191,
    "public": false,
    "updated": "2026-12-18",
    "priority": "high",
    "next": "Neue Abläufe auf STRATO abnehmen. Das Transferkomitee prüft Abweichungen anhand des aktuellen Datenstands. Komplexe Rückabwicklungen bleiben bei der Projektleitung.",
    "tests": "MySQL 8.0.46: Einreichung, Rückgabe, Wiedereinreichung und einmalige Veröffentlichung. Interviewanfrage und Antwort, Einspruch und Wiederaufnahme. Automatische Spieltags- und Winterpausenaufgaben. Gezielte Fallzuweisung mit serverseitiger Stimmprüfung und Anzeige der Marktwertabweichung. Terminfreigabe nach Zuständigkeit, Ablehnung fremder Zuständigkeit, einmaliger Protokolleintrag, Verschiebung und Aktualisierung des fmTV-Kalenders lokal auf MySQL 8.0.46 geprüft. Version 1.6 lokal auf MariaDB 11.8.10 mit Migration, Vergabe und Entzug des Ingame-Adminrangs, CSRF, Kontoverknüpfung bei gleichen und verschiedenen Passwörtern, Demo-Konto, fremder Spielidentität und unverändertem AdminCenter-Zugang geprüft. STRATO-Abnahme offen.",
    "history": [
      {"at":"2026-12-02","actor":"Projektstand","changes":{"status":{"from":"planned","to":"integrated"},"umfang":{"from":"Konzept","to":"Rollen- und Aufgabenverwaltung in der bestehenden Benutzerbearbeitung"}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.0 (Rollen und Aufgaben)","to":"1.1"},"umfang":{"from":"Aufgaben und Rollen","to":"Interne Prüfverfahren mit Abstimmungsfrist, Mindeststimmen und Interessenprüfung sowie Topspiel-Vorschläge für Ligaleiter."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.1","to":"1.2"},"umfang":{"from":"Interne Prüfung","to":"Automatische Spieltagsaufgaben, Einreichung und Veröffentlichung von Ligaberichten, Interviews aus dem TeamCenter und vertrauliche Einsprüche gegen Sportgerichtsurteile."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.2","to":"1.3"},"umfang":{"from":"Rollenbezogene Fallfreigabe","to":"Gezielte Fallzuweisung, Winterpausenaufgaben und Transfer-Prüfhinweise."}}},
      {"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.3","to":"1.4"},"umfang":{"from":"Nominierungsvorschläge","to":"Sichtbare Kandidatenliste und rollenbezogene Freigabe innerhalb der Prüffrist."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"1.4","to":"1.5"},"umfang":{"from":"Kandidatenprüfung im TeamCenter","to":"Zuständigkeitsgebundene Freigabe und Verschiebung von Liga-Galas."}}},
      {"at":"2026-12-18","actor":"Codex","changes":{"version":{"from":"1.5","to":"1.6"},"adminrang":{"from":"Ingame-Adminstatus anhand der E-Mail-Adresse","to":"Vergabe und Entzug im AdminCenter sowie automatische Verknüpfung bestätigter gleichnamiger Konten"}}}
    ]
  },
  "rmd-season-center": {
    "title": "Season Center und Saisonabschluss",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Der Saisonplaner übernimmt Berliner Standard-Spielzeiten für Profiligen, Jugend, nationale Pokale und internationale Wettbewerbe. Zentrale Verwaltung, Saisonvorschau, Administratorkalender und servergesteuerte Folgespielpläne verwenden die hinterlegten Werte.",
    "status": "testing",
    "version": "2.10.0",
    "position": 192,
    "public": false,
    "updated": "2026-12-21",
    "priority": "high",
    "next": "Vollständige Fünf-Saisons-Abnahme auf STRATO mit tatsächlichen Pokal- und Jugendrunden, Finalsequenz, Kalenderkonflikten, Scheduler-Wiederaufnahme und Serverlast durchführen. Bedienpfad des regulären Saisonplaners auf STRATO und saisonübergreifende Abschlüsse mit echtem Reservebestand abnehmen.",
    "tests": "2.10.0 isoliert auf MariaDB 11.8.10 und in Edge. Serverseitige Vorschau und Generierung mit identischer Terminlogik, 1.520 gespeicherte Profiligaspiele im regulären Scheduler, nationale Pokaltermine und chronologische Vergleichskalender für Ein- und Drei-Tage-Intervalle geprüft. Saison 2 als vollständige Terminplanung geprüft. Internationale Mehrsaison-Simulation, produktive Nachverlegung und STRATO-Abnahme stehen aus. 2.9.1 lokal auf MySQL 8.0.44 mit 19 Ligaprofilen, Spielplänen über fünf Saisonstände, Sommerzeit, Pokal-Finalzeit, zentralen und individuellen Zeiten sowie unveränderten veröffentlichten Spielterminen geprüft. Beide Admin-Seiten sind mit MySQL-Testdaten serverseitig gerendert. Edge prüfte beide Feldvarianten, Datumskopplung, Übernehmen und Wiederherstellen. MySQL 8.0.46: offene Spiele blockieren. Fehler nach einer Buchung rollen Buchung und Modulprüfschritt zurück. Wiederanlauf führt die Buchung einmal aus. Offene und geschlossene Altläufe sowie beide Entscheidungen für abgebrochene Module wurden mit Audit geprüft. Bestätigte Abschlüsse veröffentlichen das Saisonereignis über die Outbox. MySQL 8.0.44 und MariaDB 11.8.10: Migration, 19 Ligaprofile, Einplanung ab Saisonnummer, Manageransicht, Pokalfinalpuffer, gespeicherte Entwürfe und Rhythmen, Jugend- und internationale Standardzeiten, Zeitumstellung und Folgespielpläne mit virtueller Zeit geprüft. MySQL 8.0.44: gespeicherte Reservestandardzeit, Einzelzeit, Sommerzeitwechsel, Winterpause und Abgleich von Vorschau und geschriebenen Terminen im gemeinsamen Saisonplanungsdienst.",
    "history": [{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"2.9.1","to":"2.10.0"},"kalender":{"to":"Kalender-Vorschau und Generierung greifen auf dieselben Saison-Slots zu. Pokale und internationale Runden erhalten Vorrang vor Ligaspieltagen."}}},{"at":"2026-12-14","actor":"Codex","changes":{"version":{"from":"2.9","to":"2.9.1"},"umfang":{"from":"Zentrale Zeiten mit manueller Formularübernahme","to":"Automatische Vorbelegung, getrennte Terminherkunft, Wiederherstellung und gemeinsame Berliner Auflösung."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.8","to":"2.9"},"umfang":{"from":"Standardzeiten für nationale und internationale Wettbewerbe mit separater Reserveplanung.","to":"Berliner Standardzeit auch für vorhandene Reserveligen, Erhalt gespeicherter Einzeltermine und bisher fehlende Verknüpfung der Reserveliga mit dem Saisonzyklus."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.0 (Übersicht und Vorprüfung)","to":"2.1"},"umfang":{"from":"Manuell aufrufbare Vorprüfung","to":"Automatische Vorprüfung und transaktionale Prüfpunkte für Spielerübergang und vier saisonbezogene Buchungsarten."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.1","to":"2.2"},"umfang":{"from":"Vorprüfung und Ligaabschluss im AdminCenter","to":"Gemeinsamer Abschlussdienst mit Scheduler, Freigabe, nachgelagerten Ligawechseln und Folgespielplänen."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.2","to":"2.3"},"umfang":{"from":"Folgeplanung für Ligen","to":"Pokal-, Jugend- und internationale Spiele mit Qualifikation, Winterpause sowie Wiederanlauf an bestätigten Prüfpunkten."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.3","to":"2.4"},"umfang":{"from":"Wiederanlauf vor Nacharbeiten und nach dem Abschluss","to":"Wiederanlauf im Ligaabschluss und in abgesicherten Nacharbeiten mit transaktionaler Stadionabrechnung."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.4","to":"2.5"},"umfang":{"from":"Teilweise transaktionale Nacharbeiten","to":"Weitere transaktionale Buchungsmodule und nachvollziehbare Freigabe für unterbrochene Altläufe."}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"2.5","to":"2.6"},"umfang":{"from":"Prüfung manuell freigegebener Saison-Awards","to":"Automatische Liga-Nominierungen und verbindlicher Prüfstatus für geplante und noch nicht ausgewertete Saison-Awards."}}},{"at":"2026-12-10","actor":"Projektstand","changes":{"version":{"from":"2.6","to":"2.7"},"umfang":{"from":"Saison- und Award-Abhängigkeiten","to":"Gemeinsamer Kalender, kollisionsgeprüfte Entwicklungsfenster und Wartungsmonitor"}}},{"at":"2026-12-12","actor":"Projektstand","changes":{"version":{"from":"2.7","to":"2.8"},"umfang":{"from":"Manuell gepflegte Spielzeiten","to":"Zentrale Standard-Spielzeiten mit automatischer Vorbelegung und Folgespielplänen"}}}]
  },
  "rmd-club-import-review": {
    "title": "Import-Team und Vereinsprämien",
    "category": "Administration & Daten",
    "description": "Zuweisung eines Vereinsimports im TeamCenter, Einreichung und Rückgabe, administrative Freigabe und eindeutige saisonbezogene Prämienbuchung. Ohne eigenen Verein bleibt die Prämie offen.",
    "status": "integrated",
    "version": "1.1",
    "position": 194,
    "public": false,
    "updated": "2026-12-02",
    "priority": "high",
    "next": "Quellenspezifische Abweichungen zwischen Transfermarkt, FMInside und Importergebnis erfassen. Live-Abnahme der Freigabe.",
    "tests": "Lokale MySQL-Prüfung für Zuweisung, fremde Aufträge, Rückgabe, Wiedereinreichung, Wiederholung, offene Prämie und spätere Auszahlung. Unvollständige Stammdaten und Kader blockieren die Freigabe.",
    "history": [{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.0","to":"1.1"},"umfang":{"from":"Manuelle Prüfung","to":"Automatische Prüfung von Stammdaten, Kader und doppelten externen IDs vor der Freigabe."}}}]
  },
  "rmd-admin-tools": {
    "title": "Administratorkalender, Admin-Notizen und Modulhilfe",
    "category": "Administration & Daten",
    "description": "Monatskalender für Saisonereignisse, Awards und Fristen. Datensatzbezogene Admin-Notizen und in der Verwaltung pflegbare Modulhilfe.",
    "status": "integrated",
    "version": "1.1",
    "position": 193,
    "public": false,
    "updated": "2026-12-02",
    "priority": "high",
    "next": "Kalender mit TeamCenter-Terminen und zusätzlichen Job- sowie Veröffentlichungsterminen verbinden. Sichtbarkeit der Notizen je Delegationsrolle definieren.",
    "tests": "Allgemeine und datensatzbezogene Notizen anlegen, bearbeiten, archivieren, nach Bestätigung endgültig löschen und gegen gleichzeitige Änderungen schützen. Kalender zeigt Wiedervorlagen zu echten Datensätzen. Zielsystem-Abnahme steht aus.",
    "history": [{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.0","to":"1.1"},"umfang":{"from":"Datensatznotizen mit Archiv","to":"Allgemeine und Benutzer-Notizen mit Direktzugriff sowie bestätigtes Löschen aus dem Archiv."}}}]
  },
  "medien-ausbau": {
    "title": "Saisonberichte, Abstimmungen & Events",
    "category": "Medien & Community",
    "description": "Geplant sind mehr redaktionelle Spielwelt-Berichte und gemeinsame Formate für die Community.",
    "status": "planned",
    "version": "",
    "position": 240,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal"
  },
  "fan-umfeld-ausbau": {
    "title": "Fanentwicklung & Rivalitäten",
    "category": "Fans & Vereinsgeschichte",
    "description": "Die Beziehung zu den Fans soll auf sportlichen Erfolg, Ticketpreise und Entscheidungen des Managements langfristiger reagieren.",
    "status": "planned",
    "priority": "normal",
    "position": 250,
    "public": true,
    "updated": "2026-11-26"
  },
  "vereinsgeschichte-ausbau": {
    "title": "Vereinsrekorde & historische Kader",
    "category": "Fans & Vereinsgeschichte",
    "description": "Das Vereinsmuseum soll um Rekorde, frühere Kader, Vereinslegenden und ewige Tabellen ergänzt werden.",
    "status": "planned",
    "priority": "normal",
    "position": 255,
    "public": true,
    "updated": "2026-11-26"
  },
  "managerkarriere-ausbau": {
    "title": "Managerreputation & Saisonziele",
    "category": "Manageralltag",
    "description": "Die bestehende Karrierehistorie soll mit langfristigen Zielen und dem Ruf des Managers stärker verzahnt werden.",
    "status": "planned",
    "priority": "normal",
    "position": 260,
    "public": true,
    "updated": "2026-11-26"
  },
  "formular-bedienbarkeit": {
    "title": "Lesbarkeit und Zahleneingabe",
    "category": "Qualitätssicherung",
    "description": "Kontrastreiche Formularschrift und automatische Tausenderpunkte in editierbaren Mengen und Beträgen im Spiel und im AdminCenter.",
    "status": "integrated",
    "version": "",
    "position": 299,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal",
    "next": "Sichtprüfung auf STRATO bei weiteren älteren Ansichten.",
    "tests": "Mitarbeitermarkt, Vertragsformular, Berechnung und AdminCenter lokal in Edge geprüft. Neue Felder, Kopieren und Einfügen, Dezimalwerte, Grenzwerte, Zurücksetzen und Übermittlung ohne Trennzeichen geprüft.",
    "history": [
      {"at":"2026-11-26","actor":"Projektstand","changes":{"status":{"from":null,"to":"integrated"}}}
    ]
  },
  "langzeitsimulation": {
    "title": "RMD Simulation Lab",
    "category": "Qualitätssicherung",
    "description": "Isolierte Matchläufe mit Ergebnisfiltern und CSV, Kategorien- und Textabdeckung, Ursachenanalyse je Kategorie und gezielten Ereignistests. Jeder gespeicherte Lauf mit Ergebnissen lässt sich vollständig als lesbarer HTML-Bericht herunterladen. Gespeicherte Testläufe lassen sich vergleichen, pausieren und fortsetzen. Szenariobezogene Richtwerte, Ergebnisstreuung, Entwicklungsverläufe und fachliche Schnellprüfungen bleiben verfügbar. Das Lab bietet auch eine lokale Vorschau zur WorldDynamics-Ligareputation mit Faktoren, internationaler Gewichtung und Testlaufhistorie im Browser.",
    "status": "integrated",
    "version": "2.9",
    "position": 300,
    "public": false,
    "updated": "2026-12-13",
    "priority": "high",
    "next": "Neuen Qualitätslauf auf STRATO mit produktivem Textbestand abnehmen. Ausstehende Kontexte und Varianten mit fehlender Ausgabe gezielt nachprüfen. Für eine Messung des Heimvorteils das Szenario Ausgeglichen wählen. Die Abdeckung unterstützt der Szenariomix. Laufzeit für 10.000 Partien und historische Archive auf TestWS abnehmen.",
    "tests": "MySQL 8.0.46 prüft Migration und Jobregistrierung, Prüfdaten-Isolation, Kontogrenzen, konkurrierende Job-Sperre, Pause, Fortsetzen und Abbruch. Je 1.000 Partien im Ergebnis- und Qualitätsmodus lieferten mit gleichem Seed identische Ergebnisse. Kontrollierte Textdaten prüfen Wiederholungssperre, fehlende Variable, deaktivierten Text und leeren Inhalt. Edge bei 390 und 1.440 Pixeln prüft Ergebnisfilter, Coverage-Details und den gezielten Texttest. CSV-Download und Vergleich zweier gespeicherter Läufe sind am Desktop geprüft. Die räumliche Engine lieferte in zwei 12-Spiele-Läufen mit 7.964 gebündelten Textvarianten identische Ergebnisse. Version 2.0.1: MySQL 8.0.46 reproduziert Fehler 1038 bei einem Filesort mit großen JSON-Ergebnissen und 32 KiB Sortierpuffer. Die begrenzte Abfrage liefert danach 25 korrekt sortierte Archivläufe. Ursachenanalyse einschließlich Pause, Fortsetzen und archiviertem Textbestand mit kleinem Sortierpuffer geprüft. Archivfilter, Reihenfolge und JSON-Felder lokal auf MySQL 8.0.44 und MariaDB 10.4.32 geprüft. Version 2.2 lokal mit MySQL 8.0.44 und Edge geprüft. Der HTML-Export enthält Ergebnisse und Texte jenseits der ersten Seite sowie in der Oberfläche ausgeblendete Kategorien. Archivwechsel, Bestand ohne Abdeckungsdaten, bestehender CSV-Export, Zugriffsprüfung und Textdarstellung geprüft. Version 2.3 mit szenariobezogenen Kennzahlen, selektiver Anzeige gemessener Werte und Ergebnisstreuung geprüft. Lokale Archiv- und Downloadprüfung im Browser erfolgreich. Version 2.4 erläutert synthetische Szenarien und ergänzt 4-3-3 mit früher Schussanweisung gegen geduldigen Aufbau. Im lokalen 100er-Lauf entstanden 13 Abschlüsse aus dem Mittelfeld. Test mit echten Vereinsaufstellungen im regulären Spielbetrieb bleibt offen. Version 2.5 prüft Einzeltexte über die echte Ausgabepipeline, zeigt Spieleanteile je Kategorie und zählt VAR-Prüfungen getrennt von deren Folgeentscheidungen. Vier lokale Partien mit gleicher Engine und gleichem Seed zeigten identische Ergebnisse in Ergebnis- und Qualitätsmodus. Alle vier dort entstandenen Abseitsereignisse erreichten die allgemeine Textfamilie und nutzten vier verschiedene Texte. Export und Archivzugriff in Edge geprüft. Version 2.6: Vier exportierte Läufe verglichen. Lokaler 20-Spiele-Lauf mit 13.206 Testvarianten und identischen Resultaten im Ergebnis- und Qualitätsmodus geprüft. Das Lab erfasst Journalereignisse nach Ausgang, Familienkontexte und Ausschlüsse vor der Textauswahl. Archiv- und Downloadprüfung sowie Anzeige eines Ausschlusses im Kategoriedetail in Edge geprüft. Version 2.7: Vollständigen exportierten Bestand von 20.800 Textvarianten erfasst und gegen 42 Partien geprüft. 5.485 Ausgaben beim Einzeltest mit belegten Szenen, 320 ohne Ausgabe trotz Testkontext, 2.455 ohne freigegebenen Auswahlkontext, 12.501 ohne beobachteten Familienkontext, 39 deaktiviert. Alle 24 Einwurfvarianten ausgegeben. Der alte Export enthielt keine Wettbewerbs- und Kontextmetadaten. Der neue Export enthält diese Daten. Die vollständige Freigabe mit produktiver Bibliothek bleibt offen. Version 2.8: Neue Qualitätsauswertung mit 244 Kategorien ohne Familienkontext untersucht. Lokale Prüfung mit 20.800 exportierten Varianten samt Kontextbedingungen in 42 Partien über sieben Szenarien, dazu Negativfälle für falschen Schussausgang und nicht belegte Flankenstation. Der neue Kategorienstatus weist belegte taktische Kandidaten vor Auswahl aus. Edge-Archiv und Export geprüft. Vollständige Abdeckung und erneute Messung mit produktivem Bestand auf STRATO bleiben offen. Version 2.9: 416 Kategorien einschließlich der 221 offenen Kategorien aus der vorigen Prüfung mit den Journalbelegen, Textbedingungen und Auswahlgründen aus dem aktuellen STRATO-Export abgeglichen. In 72 lokalen Partien über zwölf Szenarien wurden 6.795 Varianten im Einzeltest mit belegten Szenen ausgegeben, davon 337 Varianten aus sechs der bisher offenen Kategorien. Die Messung im Szenariomix ersetzt keine getrennte Kalibrierung des Heimvorteils. 24 gepaarte Spiele bestätigten identische Spielwerte mit und ohne bevorzugte Testrotation. Im gepaarten Lauf stieg die Zahl verschiedener ausgegebener Texte von 1.496 auf 2.154. Gezielte Einzeltests für gehaltenen Strafstoß, Elfmeterschießen, Regen und Schnee mit produktivem Textstand aus dem Export bestanden. Für beide Richtungen des Sprintduellausgangs wurden je 50 Varianten ausgegeben, für Wetter vier und im Zusatzlauf für Sprintduelle auf dem Flügel 45 und Läufe hinter die Kette drei. Im nachfolgenden Szenariomix mit 72 Partien wurden 3.357 verschiedene Texte regulär und 7.319 Varianten im gezielten Einzeltest ausgegeben. Unter Einbezug des STRATO-Exports und der lokalen Prüfungen ist die Ausgabe für 18 der 221 offenen Kategorien belegt. 203 bleiben offen.",
    "history": [{"at":"2026-12-02","actor":"Projektstand","changes":{"status":{"from":"planned","to":"integrated"},"version":{"from":"","to":"1.0"}}},{"at":"2026-12-02","actor":"Projektstand","changes":{"version":{"from":"1.0","to":"2.0"},"umfang":{"from":"Sitzungsgebundene Matches und Balancing-Kennzahlen","to":"Dauerhafte Batchläufe, Ergebnisexport, Text- und Kategorienabdeckung, Ursachenanalyse, Vergleich und Event Test Bench."}}},{"at":"2026-12-03","actor":"Projektstand","changes":{"version":{"from":"2.0","to":"2.0.1"},"umfang":{"from":"Archivsortierung gemeinsam mit großen Ergebnisdaten","to":"Archiv sortiert und begrenzt Lauf-IDs und lädt danach die zugehörigen Ergebnisdaten."}}},{"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"2.1","to":"2.2"},"umfang":{"from":"CSV der Einzelergebnisse und Analyse im AdminCenter","to":"Vollständiger HTML-Bericht je Testlauf und korrigierte Ausgabe der letzten Abdeckungskategorie"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.2","to":"2.3"},"umfang":{"from":"Gemeinsame Ausgangsziele und angebotene Kategorien","to":"Szenariobezogene Vergleiche, Häufung der Ergebnisse, getrennte Kandidaten-, Kontext- und Textmessung"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.3","to":"2.4"},"umfang":{"from":"Vorgegebene Kader und verdeckte taktische Ausgangsdaten","to":"Erläuterte synthetische Szenarien, taktischer Abschlussvergleich und Kennzahl für öffentliche VAR-Torprüfungen"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.4","to":"2.5"},"umfang":{"from":"Platzhaltervorschau im Texttest und absolute Kategorienzahlen","to":"Echte Einzeltextausgabe, Anteil der Spiele je Kategorie und VAR-Prüfungen pro Spiel"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.5","to":"2.6"},"umfang":{"from":"Familienangebot und Textmessung","to":"Journalereignisse nach Ausgang und nachvollziehbare Ausschlüsse je Kategorie im AdminCenter und HTML-Bericht"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.6","to":"2.7"},"umfang":{"from":"Textausgabe und Ausschlussgründe im Export","to":"Gezielte Einwurftests, Abgleich des exportierten Bestands und Kontextmetadaten im HTML-Bericht"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.7","to":"2.8"},"umfang":{"from":"Quelle der Kategorie und Ausschlüsse des Tickers","to":"Belegte taktische Kandidaten vor der Meldungsauswahl und ergänzte Ereignisquellen"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.8","to":"2.9"},"umfang":{"from":"Ein Szenario je Lauf und gewöhnliche Textauswahl","to":"Reproduzierbarer Szenariomix und gezielte Rotation bisher selten eingesetzter Varianten in der Qualitätsprüfung"}}}]
  },
  "rmd-technology": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "high",
    "title": "RMD Technology 1.0",
    "position": 310,
    "description": "Registry für zwölf Technologien. Öffentliche Erklärung, freigegebene Roadmap-Verknüpfungen, AdminCenter, Zustandsprüfung und Simulation Lab.",
    "tests": "PHP und JavaScript syntaktisch geprüft. Edge 320, 768 und 1.440 Pixel mit Gastdarstellung, Technologiedetails, Saisonarchiv, isoliertem Lab und Adminrechteprüfung. Lokaler Match-Smoke-Test mit zwölf Spielen.",
    "next": "Produktive STRATO-Abnahme, tiefergehende Integration und Wiederholungsprüfungen der übrigen Technologiebereiche und redaktionelle Freigabe projektbezogener öffentlicher Beschreibungen.",
    "history": [
      {
        "at": "2026-12-07",
        "actor": "Projektstand",
        "changes": {
          "status": {
            "from": "planned",
            "to": "partial"
          }
        }
      }
    ]
  },
  "rmd-matchcore": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD MatchCore",
    "position": 311,
    "description": "Match-Engine, Matchdaten und Liveticker. Zugeordneter bestehender Roadmap-Eintrag match-engine.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-football-iq": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD Football IQ",
    "position": 312,
    "description": "Taktikzentrale und taktische Spielauswertung. Zugeordneter bestehender Roadmap-Eintrag taktik.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-player-evolution": {
    "category": "RMD Technology",
    "status": "testing",
    "version": "3.0.2",
    "public": false,
    "updated": "2026-12-13",
    "priority": "normal",
    "title": "RMD PlayerEvolution",
    "position": 313,
    "description": "Dezimale Entwicklungsbuchungen für Profis, Reserve und Jugend. Expliziter Entwicklungsstart, zwei Veröffentlichungen pro Saison, versionierte Faktoren, Vorschau und Monitor im AdminCenter. Die jeweils letzte unveröffentlichte Spielbuchung eines Spielers kann mit Begründung zurückgenommen werden.",
    "next": "Produktionsnahe Abnahme über zwei reguläre vollständige Spielwelt-Saisons auf STRATO samt tatsächlicher Matchsimulation und Cron-Takt. Verbleibende Dezimalpfade, Balancing bei echten Zugängen und Abgängen sowie administrative Korrektur älterer und bereits veröffentlichter Spielbuchungen vervollständigen. Echte Entwicklung aus 0 Euro über mehrere Jugend- und Profispieltage abnehmen.",
    "tests": "MySQL 8.0.44 mit registrierten Migrationen und zwei aufeinanderfolgenden Scheduler-Testzyklen, vier Entwicklungsupdates und 824 einmaligen Buchungen. Geprüft wurden Kalenderblockaden, Freigabe und Ausführungsmodi, Parallelität, Prozessabbruch, Wiederanlauf, Wiederherstellung einschließlich Marktwerthistorie, Rücknahme und Neubuchung eines Testspiels sowie HTML-Ausgabe des Monitors. Die Testzyklen verwenden eingespeiste Ergebnisse und Terminmarken. Modellsimulation mit 10.000 aus Kaderexporten abgeleiteten Profilen, davon 120 bis zu 1.800 realen Kalendertagen. Marktwertprojektion lokal mit 90 Minuten, längerer Einsatzzeit und verschiedenen Leistungswerten geprüft.",
    "history": [{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"3.0.1","to":"3.0.2"},"umfang":{"from":"Marktwertprojektion für Spieler mit und ohne Startwert.","to":"Leistungsabhängiger Markteinstieg bei 0 Euro über die bestehende Marktwertentwicklung."}}},{"at":"2026-12-10","actor":"Projektstand","changes":{"umfang":{"from":"Wöchentliche Attributübernahme","to":"Vorschau, Winterpause, Saisonende und wiederaufnehmbare Spielerbuchungen"}}},{"at":"2026-12-10","actor":"Projektstand","changes":{"umfang":{"from":"Paketweise Übernahme bei erreichbarer Spielwelt","to":"Weltweites Wartungsfenster mit Ausführungsmodi, Aufnahmeprüfung, Wiederherstellung und Freigabe"}}},{"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"3.0","to":"3.0.1"},"umfang":{"from":"Saisonupdates und Wartungsfenster","to":"Dezimale Entwicklungsbuchungen, administrativer Entwicklungsstart, Entwicklungsmonitor und geprüfter Wiederanlauf"}}}]
  },
  "rmd-worlddynamics": {
    "category": "RMD Technology",
    "status": "testing",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "high",
    "title": "RMD WorldDynamics",
    "position": 314,
    "description": "Ligastartwerte, Gewichtungen, internationale und nationale Entwicklung, Saisonhistorie und Ranglisten. Zugeordneter bestehender Roadmap-Eintrag spielwelt.",
    "next": "Erste vollständige Spielwelt-Saison auf STRATO abnehmen. Bewertungsproxies anhand mehrerer echter Saisons kalibrieren. Weitere nationale, Wettbewerbs- und Vereinsentwicklungen separat integrieren.",
    "tests": "MySQL 8.0.44: registrierte und wiederholte Migration, 22 gewichtete Startwerte, eindeutige Länderzuordnung, vollständiger Zyklus, Saison 1, echte internationale Ergebnisse, untere Liga, fehlende Teilnahme, Begrenzung auf ±3, unterschiedliche Entwicklung über mehrere Saisons, unveränderliches Archiv und Versionskonflikt. Browser prüft Vorschau, Rücksetzen und Saisonfilter."
  },
  "rmd-youth-competitions": {
    "title": "Nationale Jugendwettbewerbe und Youth League",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Nationale Jugendspielklassen mit automatischer Vormerkung, sportlicher Ersteinstufung, eindeutigen saisonbezogenen Teilnehmern und Auf- und Abstieg über die bestehende Saisonplanung.",
    "status": "testing",
    "version": "2.4.2",
    "public": false,
    "position": 319,
    "updated": "2026-12-21",
    "priority": "high",
    "next": "STRATO-Migration mit echten Altbeständen und vollständige Fünf-Saisons-Abnahme einschließlich Punkt 25. Alle Anlage- und Importwege in der Testwelt, automatische UEFA-Youth-League-Qualifikation, Jugendprämien, historische Manageransichten und Sonderkorrekturen mit echten Altdaten abnehmen. Regulären Match-Job, UEFA-K.-o.-Entscheidung und sämtliche Archivansichten zusammen auf STRATO abnehmen. Vorhandene Schweizer STRATO-Testwelt und administrative Wertungen im laufenden Mehrsaisontest abnehmen.",
    "tests": "2.4.2 auf lokaler MariaDB 11.8.10 geprüft. Schweiz und Türkei mit zwei Staffeln zu je 18 Teams, Wiederholung, Übernahme einer vorhandenen Zweitliga und unveränderte Erstligazugehörigkeit bei Neuzuordnung und Saisonanlage. 2.4.1 lokal in Edge und MariaDB 11.8.10 geprüft. 68 deutsche Kader aus vier Staffeln vor der Saison vorgemerkt, Wiederholung und automatischen Generatorabschluss geprüft, Vormerkungen in die Saison übernommen und aktive Zuordnungen geschützt. Belgien bleibt auf die Sollgröße begrenzt. Eine unvollständige mehrstufige Einteilung bleibt offen. Lokal mit MySQL 8.0.44 und MariaDB 11.8.10 geprüft. Altbestandskonflikt bleibt erhalten, eindeutig unbelegte Doppelzeile wird bereinigt. 18 Schweizer Vormerkungen ohne eigene Saison, Wiederholung und Übernahme in Saison 1. Eindeutigkeit über zwei Profiliga-Saisonreferenzen und bei parallelem Schreibzugriff. Bulk-Rollback, Verschiebung im Entwurf und belegte Sonderkorrektur anhand veröffentlichter Paarungen. Neuzugang bei voller Staffel, 68 deutsche Teams, reproduzierbare Ersteinteilung, 1.088 Spielansetzungen mit Freilosen, Wiederholung der Planung, Auf- und Abstieg, einmalige Meister- und Aufstiegsprämien, historische Zugehörigkeit und serverseitig gerenderte Adminvorschau. Frühere Prüfung umfasste 19 Staffelprofile und 356 Kader aus zwölf Nationen, den Altersstichtag, konfliktfreie Anstoßzeiten, dynamische Abstiegsmarker sowie öffentliche Tabellen in Edge bei 390 und 1440 Pixeln. MySQL 8.0.44 und MariaDB 11.8.10 bestätigen Landesalias, Sichtbarkeit eines unvollständigen Kaders, leere Profilstatistik und getrennte nationale und internationale Profilspiele. MySQL 8.0.44 und MariaDB 11.8.10 mit 19 Staffeln und 1.088 Testansetzungen geprüft. 3:0, 0:3, Beidseitige Nichtantretung, Tabellenneuberechnung, leeres Jugendteam, fehlende individuelle Spielerdaten und einmalige administrative K.-o.-Entscheidung mit lokalen Daten geprüft. MySQL 8.0.44: synthetischer Schweizer Altbestand mit 18 Vereinen und 72 Jugendspielern unter Landesalias erkannt, zugeordnet, erneut verwendet und mit 306 Spielen je Saison geplant.",
    "history": [{"at":"2026-12-21","actor":"Codex","changes":{"version":{"from":"2.4.1","to":"2.4.2"},"umfang":{"to":"Je eine zweite U19-Liga für die Schweiz und die Türkei mit Bestandsschutz bei erneuter Zuordnung."}}},{"at":"2026-12-20","actor":"Codex","changes":{"version":{"from":"2.4","to":"2.4.1"},"umfang":{"to":"Vormerkungen für vollständige mehrstufige Jugendwettbewerbe vor der ersten Saison, auch beim Abschluss des Testweltlaufs."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.3","to":"2.4"},"umfang":{"from":"Landesalias in Vereinserkennung und Trennung von Ligazugehörigkeit und Spielfähigkeit.","to":"Landesalias auch bei Zuordnung und Saisonreferenz, inklusive normalisierter Ländergruppen im zentralen Saisonlauf."}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.2","to":"2.3"},"umfang":{"from":"Kaderprüfung bei Planung und Spielsimulation.","to":"Kaderzustand als Planungshinweis. Administrative Jugendwertungen mit null Punkten bei beidseitiger Nichtantretung."}}},{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":"Manuell verwaltete Jugendligen","to":"Nationale Staffelprofile und saisonbezogene Teilnehmerplanung"}}},{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":"Nationale saisonbezogene Teilnehmerplanung","to":"Automatische Vormerkungen, Zuordnungsvorschau und eindeutige Datenbankzuordnung pro Spielweltsaison"}}},{"at":"2026-12-13","actor":"Codex","changes":{"version":{"from":"2.1","to":"2.2"},"umfang":{"from":"Landesvergleich per gespeicherter Bezeichnung und Kaderprüfung bei Zuordnung","to":"Landesalias aus CompetitionCore, getrennte Kader- und Einsatzprüfung sowie korrigierte Jugendprofilabfrage"}}}]
  },
  "rmd-competition-rewards": {
    "title": "Wettbewerbsfinanzen und Vereinsinitialisierung",
    "category": "Spielwelt & Wettbewerbe",
    "description": "Dauerhafte nationale Pokaldefinitionen, Preisgeldstaffeln nach Ligagröße, saisonbezogene Prämien und einheitliches Anfangsbudget neuer Profivereine.",
    "status": "testing",
    "version": "2.0",
    "position": 320,
    "public": false,
    "updated": "2026-12-12",
    "priority": "high",
    "next": "Fünf-Saisons-Abnahme auf STRATO und Vergleich mit Wirtschaftsmonitor. Alle manuellen und externen Importwege, Reserveaufstieg, Testwelt-Masseninitialisierung, Korrekturbuchungen und Prämienentwicklung von Saison 3 auf Saison 4 unter regulärer Serverlast abnehmen.",
    "tests": "MySQL 8.0.44 und MariaDB 11.8.10: zwölf Pokale auf vorhandener Basis eingerichtet, alternativen Portugal-Pokal unter gleicher ID übernommen, Scottish-Cup-Altwerte erhalten, Migration wiederholt, Preisgeldstaffeln mit 12, 18, 20 und 24 Plätzen geprüft. Neue Einstellung in der Vorlage bei unveränderter Saisonfestschreibung. Startbudget des Generators und keine automatisch angelegten Reserven. Managerlose Vereine erhielten Liga-, DFB-Pokal- und Champions-League-Prämien über das Finanzjournal. Wiederholung führte zu keiner Doppelbuchung. Freundschaftsspiele und Altsaisons wurden im Spielprämienlauf nicht nachvergütet.",
    "history": [{"at":"2026-12-12","actor":"Codex","changes":{"umfang":{"from":"Getrennte Preisgeldlisten und verschiedene Startbudgets","to":"Zentrale Wettkampfvorlagen, saisonbezogene Preisgeldstände und einheitliches Startbudget"}}}]
  },
  "rmd-competition-core": {
    "title": "RMD CompetitionCore",
    "category": "RMD Technology",
    "status": "testing",
    "version": "0.9",
    "public": false,
    "position": 319,
    "updated": "2026-12-12",
    "priority": "high",
    "description": "Das Competition Center bündelt den bestehenden AdminCenter-Wettbewerbsbereich in sechs Kategorien. Es zeigt vorhandene Spiel-, Vertrags- und Buchungsdaten, gekennzeichnete Zielbudgets, die feste internationale Startplatzverteilung, die Übernahme der Youth-League-Teilnehmer und eine Preisgeldvorschau. Bestehende Fachverwaltungen bleiben verknüpft. Die Migration 202612120005 hinterlegt die 19 RMD-Ligaprofile, und der Simulationsbetrieb steuert den Engine-Einstieg unabhängig vom öffentlichen Liga-Modus.",
    "next": "Fünf aufeinanderfolgende vollständige Spielwelt-Saisons im regulären Scheduler und Job Runner mit produktionsnahen Liga-, Vereins- und Kaderdaten abnehmen. Archiv, Manageransichten, Statistiken und PlayerEvolution mit den normalen Match-Beobachtern durchgängig prüfen. STRATO-Abnahme steht aus.",
    "tests": "Competition-Center-Ansichten lokal auf MySQL 8.0.44 mit historischem Testbestand ausgeführt. Berechtigungen, Formularschutz, Pokalregelvalidierung, Erhaltung vorhandener Prämien und Preisgeldvorschau geprüft. Sortierung und Seitenwechsel im Browser bei 420 Pixel Breite geprüft. Version 0.5 auf MySQL 8.0.44 geprüft. Die integrierte Migration korrigiert die österreichische Bundesliga bei unveränderter Liga-ID. Die Qualifikation der Folgesaison wurde mit 108 eindeutigen Vereinen, Unterbelegung, Pokalsiegern, Titelverteidigern und erneutem Aufruf geprüft. Die Kaderprüfung verwendet beim U19-Stichtag die Geburtsdaten. Version 0.6 prüft auf MySQL 8.0.44 die wiederholbare Vorlagenmigration, die feste Rangzuordnung, 108 eindeutige Profivereine, 36 zugehörige Jugendteams sowie den Abbruch bei fehlenden Plätzen, doppelten Vereinen, Sperren und fehlender Jugendberechtigung. Version 0.7 stellt auf MySQL 8.0.44 die zwölf nationalen Pokale mit fünf Testvereinen, Vorrunde und Freilosen bereit. Die Auslosung und Fortschaltung bis zu den Finals wurden mit gesetzten Testergebnissen geprüft. In der Youth League wurden 36 Testkader freigegeben. Die Match-Engine lieferte 108 Liga- und 23 K.-o.-Ergebnisse mit drei Elfmeterschießen und einer Entscheidung in der Verlängerung. Version 0.8 zieht die Youth League im Hintergrund und veröffentlicht direkt auf der Wettbewerbsseite. Die Migration für alte Youth-Shows wurde wiederholt angewendet und erhielt die Spielansetzungen sowie die Vergleichsauslosung der Champions League. Zwei separate Youth-League-Testläufe auf MySQL 8.0.44 mit 36 freigegebenen Jugendteams, je 108 Liga- und 23 K.-o.-Spielen und eingespeisten Match-Engine-Ergebnissen erreichten das Finale. Ein tatsächlicher Prozessabbruch während der Teilauszahlung wurde für die nationalen Pokale und separat für die Youth League getestet. Wiederanlauf, 70/30-Aufteilung, Kumulierung, Buchungsreferenzen und Nachbuchung historischer Youth-League-Ansprüche wurden lokal geprüft. Die Vererbung des automatischen Saisonplans über zwei Übergänge und der Spielerprofilfilter für saisonübergreifende Spieltermine wurden separat geprüft. Zwei vollständige aufeinanderfolgende Spielwelt-Saisons im regulären Job Runner wurden damit noch nicht abgenommen. Die öffentliche Zielübersicht unter Spielwelt → Ligen & Wettbewerbe wurde in Edge bei 390 und 1440 Pixeln gerendert. 19 Profiligen, 356 Plätze, zwölf Pokale mit 344 Spielen, Qualifikationsgrößen, Freilose, DFB-Pokalrunden und gemeinsamer Pokalkalender wurden anhand der Seitendaten geprüft. MySQL 8.0.44 bestätigte die Wiederholbarkeit der 19 Ligaprofile, die sieben geschlossenen Ligen, die Routing-Auswahl, Zugriff auf erlaubte Pokalspiele und Spielerprofile und den Schutz des Vereinsbudgets bei regulären Buchungen. Ein aktives und ein Hintergrundligaspiel liefen mit DiscreteSpatialMatchStrategy bis zum Abpfiff. Match-Ereignisse, Spielerstatistiken, Zuschauerzahlen und je eine tatsächliche Ticketbuchung wurden gespeichert.",
    "history": [{"at":"2026-12-10","actor":"Codex","changes":{"version":{"from":"0.1","to":"0.2"},"umfang":{"from":"Einzelne Prämienvorschau mit zusätzlicher Liga-Grundvergütung","to":"Fünf Vereinsrechnungen mit TV-Grundversorgung samt Finanzierungsprüfung und Stressmodell"}}},{"at":"2026-12-10","actor":"Codex","changes":{"version":{"from":"0.2","to":"0.3"},"umfang":{"from":"Wirtschaftssimulation für fünf Vereine","to":"Integrierte Zielkonfiguration für zwölf Nationen und Prüfung der Saisonvorbereitung"}}},{"at":"2026-12-10","actor":"Codex","changes":{"version":{"from":"0.3","to":"0.4"},"umfang":{"from":"Zielkonfiguration und Saisonvorbereitung in der Wettbewerbsverwaltung","to":"Kategorisiertes Competition Center mit Datenansichten, Prüfungen und bestehenden Verwaltungsabläufen"}}},{"at":"2026-12-10","actor":"Codex","changes":{"version":{"from":"0.4","to":"0.5"},"umfang":{"from":"Kandidatenprüfung im Competition Center","to":"Startlistenvergabe für drei internationale Profiwettbewerbe beim Saisonwechsel sowie U19-Kaderprüfung anhand der Geburtsdaten"}}},{"at":"2026-12-10","actor":"Codex","changes":{"version":{"from":"0.5","to":"0.6"},"umfang":{"from":"Startlistenvergabe mit variablen Nationenquoten","to":"Dauerhaft drei Startplätze je Profiwettbewerb und Nation anhand fester Tabellenränge. Die 36 Jugendteams werden aus der CL-Startliste übernommen. Die Fünfjahreswertung dient dem statistischen Vergleich."}}},{"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"0.6","to":"0.7"},"umfang":{"from":"Feste internationale Vergabe und Kaderprüfung","to":"Scottish-Cup-Wettbewerbsanlage, nationale Pokalprämien, Youth-League-Kaderfreigaben, Auslosungen, Spielplan, K.-o.-Phase und zweckgebundene Preisgelder"}}},{"at":"2026-12-11","actor":"Codex","changes":{"version":{"from":"0.7","to":"0.8"},"umfang":{"from":"Youth-League-Auslosungen in fmTV und einmalige Planung der Folgesaison","to":"Youth-League-Auslosung im Hintergrund, automatische Folgeplanung, korrigierte Prämienbuchungen und nach Wettbewerben filterbare Jugendspielerstatistiken"}}},{"at":"2026-12-12","actor":"Codex","changes":{"öffentliche Übersicht":{"from":"Übersicht mit 25 Ligen","to":"Zielstruktur mit 19 Profiligen, Staffelgrößen, Betriebsarten und Pokalformaten"}}},{"at":"2026-12-12","actor":"Codex","changes":{"version":{"from":"0.8","to":"0.9"},"umfang":{"from":"Öffentliche Zielübersicht bei vorhandenen Liga-Einstellungen","to":"Migration der 19 Ligaprofile und voller Match-Pfad für aktive und Hintergrundligen"}}}]
  },
  "rmd-economy-core": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD EconomyCore",
    "position": 315,
    "description": "Buchungen, saisonbezogene Finanzen und Sponsoring. Der zentrale Finanz- und Vertragsschutz erfasst freie Vereine, Hintergrundvereine und zugehörige Reserven. Reguläre Einnahmen bleiben erhalten, die Verbandssteuer wird bei aktivem Schutz vom System bezahlt.",
    "next": "Den integrierten Fünf-Saisons-Lauf einschließlich Sport, Vertragswechseln und Wirtschaftsmonitor in der getrennten Testwelt abnehmen."
  },
  "rmd-fan-pulse": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD FanPulse",
    "position": 316,
    "description": "Fansystem, Transfer-Hype und Fanstimmung. Zugeordneter bestehender Roadmap-Eintrag fans.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-transfer-logic": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD TransferLogic",
    "position": 317,
    "description": "Direkttransfer, Verträge, Abschluss und Archiv. Zugeordneter bestehender Roadmap-Eintrag negotiation-center.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-data-core": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD DataCore",
    "position": 318,
    "description": "Gemeinsame Stammdaten und saisonbezogene Ligawertungen. Zugeordneter bestehender Roadmap-Eintrag spielerdaten.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-media-dynamics": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD MediaDynamics",
    "position": 319,
    "description": "Medienzentrum, vorhandene Redaktion und Transferberichte. Zugeordneter bestehender Roadmap-Eintrag medien.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-club-dna": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD ClubDNA",
    "position": 320,
    "description": "Vereinsgeschichte und Identitätsbausteine. Zugeordneter bestehender Roadmap-Eintrag club-culture.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-performance-core": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD PerformanceCore",
    "position": 321,
    "description": "Kurzfristige Leistungsfähigkeit und Trainingswirkung. Zugeordneter bestehender Roadmap-Eintrag training.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-season-flow": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD SeasonFlow",
    "position": 322,
    "description": "Bestehende Saisonplanung, Abschlussereignisse und Folgesaison. Zugeordneter bestehender Roadmap-Eintrag rmd-season-center.",
    "next": "Integration an den vorhandenen Spielabläufen weiter vertiefen und im TestWS abnehmen."
  },
  "rmd-event-system": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD Event System",
    "position": 323,
    "description": "Bestehende Domain-Event-Outbox bleibt maßgeblich. Eine separate WorldDynamics-Projektion verarbeitet das vorhandene Saisonabschlussereignis.",
    "tests": "MySQL 8.0.44 prüft Wiederholung des Saisonereignisses und den kontrollierten Wiederanlauf nach einem erzwungenen Projektionsfehler. Vor vollständigem Abschluss entsteht kein Snapshot. Transferraten, Leihe, Rollback und bestehende Transferauswirkungen lokal erneut geprüft.",
    "next": "Infrastrukturübergreifenden Parallel- und Wiederanlauftest auf STRATO durchführen."
  },
  "rmd-technology-center": {
    "category": "RMD Technology",
    "status": "partial",
    "version": "1.0",
    "public": false,
    "updated": "2026-12-07",
    "priority": "normal",
    "title": "RMD Technology Center",
    "position": 324,
    "description": "AdminCenter-Bereich für Registry, Abhängigkeiten, Ligakonfiguration, Konfigurationshistorie und Einblick in Ereignisse und Diagnosen.",
    "next": "AdminCenter mit bestehenden Rollenzuordnungen und Datenqualitätsverweisen auf STRATO prüfen."
  },
  "testsaison": {
    "title": "Testsaison (gestartet)",
    "category": "Weg zum Spielstart",
    "description": "Die Testsaison läuft. In ihr prüfen wir die Abläufe der Spielwelt über den Saisonverlauf.",
    "status": "testing",
    "position": 309,
    "public": true,
    "updated": "2026-12-13",
    "priority": "high"
  },
  "admincenter-layout": {
    "title": "Layout-Verbesserungen im Admin-Panel",
    "category": "Administration & Daten",
    "description": "Wir überarbeiten die Verwaltungsansichten, damit Tabellen, Filter und Vorschauen übersichtlicher bedienbar sind.",
    "status": "development",
    "position": 26,
    "public": true,
    "updated": "2026-12-13",
    "priority": "normal"
  },
  "beta": {
    "title": "Beta-Testphase",
    "category": "Weg zum Spielstart",
    "description": "Ausgewählte Manager sollen den vollständigen Spielbetrieb testen und Rückmeldung geben.",
    "status": "planned",
    "version": "",
    "position": 310,
    "public": true,
    "updated": "2026-11-26",
    "priority": "high",
    "next": "Freigabekriterien, Testfälle und Rückmeldewege abstimmen.",
    "tests": "Technische Einladung und Beta-Freigabe sind im Portal vorhanden. Vollständige Beta-Abnahme offen."
  },
  "spielstart": {
    "title": "Offizieller Spielstart",
    "category": "Weg zum Spielstart",
    "description": "Sommer 2027 nach Abschluss der Sommertransferphase ist das angestrebte Zeitfenster. Der Termin hängt von Qualitätssicherung und Beta ab.",
    "status": "planned",
    "version": "",
    "position": 320,
    "public": true,
    "updated": "2026-11-26",
    "priority": "normal"
  }
}
ROADMAP_JSON;
