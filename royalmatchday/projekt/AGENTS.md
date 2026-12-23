# Royal Matchday

## Modulübergreifende Integration

- Bestehende und neue Systeme von Royal Matchday technisch, funktional und optisch miteinander verbinden. Vor Änderungen produktive Routen, Implementierungen, Abhängigkeiten, Hintergrundjobs, Datenquellen, Datenbankbeziehungen und Schnittstellen ermitteln.
- Betroffene ältere Funktionen, Navigation, Verlinkungen, Berechtigungen und Sichtbarkeit gemeinsam anpassen. Veröffentlichungen, gespeicherte IDs, Inhalte und Historien bei der Ablösung erhalten. Redundante Implementierungen konsolidieren und veraltete Komponenten nach erfolgreicher Ablösung und Abhängigkeitsprüfung entfernen.
- Das gemeinsame Designsystem und vorhandene Komponenten weiterverwenden. Vor Abschluss die betroffenen Module, Schnittstellen und abhängigen Funktionen mit isolierten Daten auf Funktion, Berechtigungen und Regressionen prüfen. Erst nach dokumentierter Abnahme den Abschlussstatus setzen.
- Technische Zielumgebung ist STRATO mit MariaDB 11.8.10. Datenbankänderungen im vorhandenen Migrationssystem durchführen und den Bestandsschutz sowie wiederholbare Ausführung prüfen.

## Entwicklungsroadmap

Die Entwicklungsroadmap gehört zur Abnahme jedes Entwicklungsauftrags.

- Vor der Umsetzung den betroffenen Roadmap-Eintrag und seine Kategorie prüfen. Die gemeinsame Datenbasis besteht aus den versionierten Einträgen in `content/development-roadmap-data.php` und den im AdminCenter gespeicherten Änderungen derselben Einträge.
- Bei jeder Änderung am Entwicklungsstand den vorhandenen Eintrag anhand seiner stabilen Kennung aktualisieren. Neue Funktionen oder eigenständige Unterfunktionen in der passenden Kategorie ergänzen. Reine Fehlerkorrekturen beim zugehörigen Funktionsbereich dokumentieren.
- Aktualisierungsdatum und bekannte Version pflegen. Einen Status nur auf Grundlage der tatsächlichen Umsetzung und der durchgeführten Tests setzen. **Integriert** bedeutet im Projekt vorhanden. **Fertiggestellt** setzt die abgeschlossene Umsetzung und alle für den Eintrag erforderlichen Abnahmetests voraus.
- Offene Fehler, nächste Arbeiten, ausstehende Tests und die konkrete Abnahme in den internen Feldern dokumentieren. Für Änderungen am versionierten Eintrag die Historie bei wesentlichen Status- oder Umfangsänderungen mit Datum, Bearbeiter und Vorher-/Nachher-Werten ergänzen. Änderungen im AdminCenter werden automatisch protokolliert.
- Projektbezogene Veröffentlichungen über dieselben Einträge steuern. Nur freigegebene Einträge und öffentliche Beschreibungen gelangen auf die Projektwebsite. Interne Befunde, Testnotizen, Prioritäten und Änderungshistorien gehören ins AdminCenter.
- Bestehende Einträge und Verläufe erhalten. Vor neuen Einträgen nach bereits vorhandenen Titeln und Funktionsbereichen suchen. Im AdminCenter gepflegte Felder haben Vorrang, bis sie dort abgestimmt und geändert wurden.
- Im Abschluss festhalten, welcher Eintrag geprüft oder aktualisiert wurde und welche Abnahme gegebenenfalls noch offen ist. Bei Arbeiten ohne Auswirkung auf die Roadmap genügt eine nachvollziehbare Prüfung.

## Öffentliche Roadmap und Feature Center

- Bei jedem abgeschlossenen Entwicklungsauftrag zuerst Umsetzung und Abnahme prüfen und den technischen Roadmap-Stand mit der stabilen Kennung pflegen.
- Betroffene Feature-Kategorien und Teilfunktionen prüfen. Öffentliche Beschreibungen, Versionen, Bilder und Entwicklertagebücher aktualisieren oder als Entwurf vorbereiten. Mehrere Feature-Kategorien dürfen auf denselben technischen Roadmap-Eintrag verweisen.
- Den Freigabestatus getrennt vom technischen Status führen. Interne Informationen, Admin-Werkzeuge und unangekündigte Projekte bleiben intern. Neue öffentliche Inhalte redaktionell zur Freigabe vorlegen.
- Öffentliche Roadmap, Feature-Details und Startseitenbereiche auf übereinstimmende Status prüfen. Die Startseitenübersicht folgt den freigegebenen Daten automatisch.
