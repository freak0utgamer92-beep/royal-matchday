# Regionaler OSM-Import für Blueprint FM

## Installation auf STRATO

1. Die Projektdateien aus dem ZIP relativ zum bestehenden Websoccer-Hauptordner kopieren.
2. Im AdminCenter unter „Datenbank und Migrationen“ die Migration **202611100004** ausführen, falls sie noch nicht installiert ist. Dieser Nachtrag benötigt keine weitere Migration. Sie legt drei neue Tabellen an. Die Anwendung lädt weiterhin alte Standort-, Import- und Entwurfsdaten.
3. `config/club-ground-regional.example.php` nach `config/club-ground-regional.local.php` kopieren. Unter `worker_secret` ein zufällig erzeugtes eigenes Geheimnis mit mindestens 32 Zeichen setzen, etwa die Ausgabe von `php -r "echo bin2hex(random_bytes(32));"`. Das Geheimnis beim Worker als Umgebungsvariable `BLUEPRINT_GROUND_WORKER_SECRET` hinterlegen.
4. Der automatische Generator nutzt gespeicherte Importteile, Cache und Regionalaufträge. Eine alte Einstellung `public_fallback` wird nicht ausgewertet. Die bestehende Konfiguration kann beibehalten werden.
5. Den vorhandenen STRATO-Cron für den zentralen Scheduler beibehalten. Der Job `groundauto` verarbeitet die Generatoraufträge. Der getrennte Worker lädt und extrahiert regionale OSM-Dateien und meldet Ergebnisse über HTTPS.

## Worker auf einem vorhandenen Rechner starten

Python 3 und die Abhängigkeiten aus `requirements.txt` genügen. Für Windows ist Python 3.12 oder neuer mit 64 Bit geeignet. Der Ordner für den Cache sollte auf einer lokalen Platte mit ausreichend freiem Speicher liegen.

```powershell
py -m venv .venv
.\.venv\Scripts\python.exe -m pip install -r requirements.txt
.\.venv\Scripts\python.exe worker.py --endpoint https://DEIN-WEBSOCCER/webservices/clubGroundRegional.php --cache D:\BlueprintOSM
```

Die Befehle im Ordner `tools/ground-regional` ausführen. Zuerst denselben Worker-Befehl mit `--check` ausführen. Bei Erfolg meldet er PHP- und MySQL-Version. Danach ohne `--check` starten und im AdminCenter einen fehlenden Ausschnitt verfolgen. „Worker-Zugang eingerichtet“ bestätigt die Serverkonfiguration. „OSM-Worker verarbeitet den Ausschnitt“ setzt einen tatsächlich beanspruchten Auftrag voraus. Für einen geplanten einzelnen Aufruf `--once` anhängen. Unter Windows in der Aufgabenplanung für diesen Aufruf „Keine neue Instanz starten“ auswählen. Mit `--refresh` können vorhandene Regionaldownloads regelmäßig aktualisiert werden. Der Worker verwendet aktualisierte Dateien für weitere Ausschnitte. Bereits gespeicherte MySQL-Ausschnitte behalten ihren Datenstand und bleiben wiederverwendbar.

Mit `--max-download-mib` lässt sich die maximale Dateigröße pro Download einstellen, mit `--refresh-hours` das Mindestalter vor einer Aktualisierung. Vorgabe sind 4096 MiB und 168 Stunden. Windows verwendet einen lokalen RAM-Knotenindex. Linux verwendet einen plattenbasierten Knotenindex. Sehr große Landesdateien benötigen entsprechend Speicher und Zeit. Bei fehlender Region oder dauerhaftem Fehler zeigt der Generator die Ursache an. Nach Korrektur kann `--retry-failed` erschöpfte Regionalaufträge und ergebnislose Standortabfragen wieder freigeben. Den Worker anschließend regulär ausführen und bei bereits vorliegenden unvollständigen Entwürfen „Fehlende Geodaten ergänzen“ verwenden.

## Regionale Daten und vorbereitete Dateien

Bestätigte Vereinsstandorte haben Vorrang. Andernfalls sucht der Worker im OSM-Index des passenden Regionalextrakts nach plausiblen Stadion-, Trainings- und Verwaltungsobjekten. Treffer bleiben bis zur Admin-Prüfung Vorschläge. Für einen bekannten Ausschnitt wählt er den kleinsten Geofabrik-Extrakt mit ausreichender Abdeckung. Ohne bekannte Koordinaten nutzt er Stadt, Land und Vereinsdaten. Ein ISO-Ländercode in den Stammdaten erleichtert die Zuordnung. Bei neuen Städten nutzt der Worker bei Bedarf den lokalen [GeoNames-Ortsindex unter CC BY 4.0](https://download.geonames.org/export/dump/readme.txt), um einen passenden kleineren OSM-Extrakt zu finden. Vereinsstandorte selbst stammen aus OSM oder bestätigten Stammdaten.

`--region-map C:\BlueprintOSM\regionen.json` kann Orte genauer zuordnen oder geprüfte vorbereitete Dateien einbinden. Schlüssel für Orte sind normalisierte Ländernamen bzw. ISO-Codes und optional die Stadt, z. B. `de/munchen`. Die Grenzen stehen in der Reihenfolge Süd, West, Nord, Ost und müssen die vollständige Abdeckung des vorbereiteten Extrakts beschreiben.

```json
{
  "places": { "de/munchen": "oberbayern" },
  "files": {
    "oberbayern": {
      "path": "D:/BlueprintOSM/oberbayern.osm.pbf",
      "bounds": [47.8, 11.1, 48.4, 12.0],
      "data_at": "2026-11-09"
    }
  }
}
```

Das Beispiel zeigt das Format. Die Grenzen und den Datenstand anhand der eigenen Datei setzen. Unterstützt werden OSM-PBF, OSM-XML (`.osm` oder `.xml`) und vorbereitetes WGS84-GeoJSON. GeoJSON muss OSM-Featurekennungen als `properties.osm_type` und `properties.osm_id` sowie OSM-Tags enthalten. Für die automatische Standortsuche OSM-PBF oder OSM-XML verwenden. Der Expertenmodus mit bestehendem Overpass-JSON-/OSM-XML-Upload bleibt verfügbar.

Der Pool speichert Ausschnittgrenzen, Datenstand, Quellenadresse und Geometrien. Überlappungen werden geprüft und nur fehlende Rechtecke an den Worker übergeben. Alte erfolgreiche Overpass-Teilimporte bleiben für identische Abfragen verfügbar. Bereits gespeicherte Teile werden auch bei alten Overpass-Sperren verarbeitet. Bei einer teilweise importierten Quelle ergänzt der Worker die fehlende Kachel aus dem regionalen Extrakt. Alte Teile bleiben unverändert. Der ehemalige Overpass-Tageszähler hat keine Wirkung mehr.

Regionale Extrakte stammen von [Geofabrik](https://www.geofabrik.de/data/download.html). Die Daten stammen von [OpenStreetMap-Mitwirkenden und stehen unter ODbL 1.0](https://www.openstreetmap.org/copyright). Für selbst vorbereitete Dateien ausschließlich entsprechend lizenzierte OSM-Daten verwenden.

## Abnahme

- `python -m unittest test_worker` im Worker-Ordner prüft OSM-XML, GeoJSON und leere Ausschnitte.
- `python live_fixtures.py --cache <Cache> --output <Testdaten>` erstellt Testausschnitte aus echten Extrakten.
- `GROUND30_MYSQL_PORT` und `GROUND31_FIXTURES` setzen, dann `php tests/club-ground-regional.php` mit einer isolierten MySQL-8.0-Instanz starten. Das Skript verwendet ein separates Testschema.
- Im AdminCenter Bayern auswählen und einen laufenden Auftrag weiterverarbeiten. Wenn Quellen bereits als fehlend abgeschlossen wurden, nach Einrichtung des Workers „Fehlende Geodaten ergänzen“ verwenden. Bei vollständiger MySQL-Abdeckung sollte der Worker für diese Ausschnitte keinen weiteren Auftrag erhalten. Beim ersten Aufruf eines neuen Ausschnitts sollten ein Regionalauftrag und nach dem Worker-Lauf eine Quellvorschau erscheinen.
- Ein unbekannter Standort ohne eindeutige OSM-Namen, Tags oder Vereinsstammdaten kann eine Admin-Zuordnung erfordern. Die vorhandenen Freigaben bleiben erforderlich. Geometrien sind keine Fassaden- oder Architektur-Assets.


## STRATO-SSH und manueller Overpass-Zugang

Wer den Worker direkt im STRATO-Paket betreiben will, prüft über SSH zuerst `python3 --version`, die Installation der Abhängigkeiten und den vollständigen Lauf mit `--once`. Große Extrakte benötigen genug Speicher und Laufzeit. Der zentrale PHP-Scheduler verarbeitet Aufträge unabhängig davon, wo der Worker läuft. STRATO beschreibt die Verfügbarkeit des eigenen Cron-Angebots nach Plattform und nennt eine Laufzeitbegrenzung für Hosting-Cronjobs. [STRATO-Anleitung für Cronjobs](https://www.strato.de/faq/hosting/so-einfach-richten-sie-ihre-cron-jobs-ein/)

Für den öffentlichen Abruf im manuellen Import kann `manual_overpass` in `config/club-ground-geo.php` ausdrücklich aktiviert werden. Standardmäßig ist die Option aus. In `overpass_policies` können pro Host `min_interval_seconds`, `retry_429_seconds` und `retry_503_seconds` gesetzt werden. Konservativere Vorgaben der jeweiligen Anbieter dort eintragen. Antwort-Header `Retry-After` haben Vorrang, wenn sie länger sind. Der automatische Generator verwendet diesen Weg auch mit gesetzter Option nicht. [Nutzungs- und Ressourcenregeln der öffentlichen Overpass-Instanz](https://dev.overpass-api.de/overpass-doc/en/preface/commons.html)

## Auftrag #14 nach dem Update

Bayern auswählen und „Gespeicherten Auftrag fortsetzen“ verwenden oder den laufenden Scheduler arbeiten lassen. Ein aktiver Auftrag übernimmt seine bisherigen IDs und gespeicherten Importteile. Falls der Auftrag bereits in der Ergebnisprüfung liegt, „Fehlende Geodaten ergänzen“ verwenden. Bestehende Prüffassungen bleiben erhalten. Unvollständige oder leere Ergebnisse sind keine fertigen Geländefassungen.

## Testergebnis

- PHP 8.4.27 und MySQL 8.0.46. Der anhand der gemeldeten Stände nachgestellte Auftrag #14 lief mit gespeicherter Wartezeit von 49.000 Sekunden weiter. Säbener Straße verarbeitete ihre 8/8 Teile vor der Worker-Rückmeldung. Campus behielt alle sechs Teile und ergänzte nur die fehlende Kachel. Allianz Arena wechselte vom alten Fehler in den Regionalimport. Auftrag und Quellimporte behielten ihre IDs.
- Manchester United und Real Madrid wurden mit echten OSM-Ausschnitten geprüft. Bei Bolton Wanderers wurde Greater Manchester über den Ortsindex bestimmt. Stadion und Trainingsgelände wurden ohne öffentliche Overpass-Abfrage bis zur Quellvorschau verarbeitet. Für FC Andorra wurde das in den Teststammdaten hinterlegte Stadion zugeordnet. Der fehlende Trainingsstandort blieb offen.
- Der lokale Python-Worker meldete sich am PHP-Handler an, extrahierte einen Andorra-Ausschnitt aus einem echten PBF und speicherte 722 Geometrien in MySQL. Die Worker-Prüfung mit `--check` und die Weiterverarbeitung im zentralen PHP-Scheduler wurden in der isolierten Installation ausgeführt.
- Die ergänzten Regressionstests lieferten 20 Kontingent-/Neustartprüfungen und 76 MySQL-/HTTP-Prüfungen. Die Worker-Formattests lieferten drei Prüfungen.
- Das alte Overpass-Tageslimit blockierte den optionalen Anbieterabruf im Test nicht. HTTP 429 und 503 wurden mit Retry-After pro Host geprüft.
- Der STRATO-Testendpunkt antwortete ohne Worker-Zugang mit HTTP 403. Die authentifizierte Verarbeitung des echten Auftrags #14 und die Python-Ausführbarkeit im konkreten STRATO-Paket wurden nicht verifiziert.