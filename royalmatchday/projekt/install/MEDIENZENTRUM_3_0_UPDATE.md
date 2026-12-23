# Medienzentrum 3.0 Update

Dieses Update verbindet Kurzmeldungen, Geruechte, bestaetigte Transfers,
Analysen und Kolumnen zu einem gemeinsamen, ereignisbasierten Redaktionssystem.

## Installation

1. Die Dateien aus dem Update-Paket in das Projektverzeichnis hochladen und
   vorhandene Dateien ersetzen.
2. Im AdminCenter unter Datenbankmigrationen die Migration `202608260001`
   `Medienzentrum 3.0 Redaktionssystem` ausfuehren.
3. Danach die Medienzentrum-Einstellungen speichern und den Reporter-/Joblauf
   einmal ausfuehren.

Die Migration ist idempotent. Sie kann bei einem bereits aktualisierten
System erneut geprueft werden, ohne die Medienhistorie zu loeschen.

## Verhalten nach dem Update

- Der Social Feed bleibt ein kurzer Reporter- und Nachrichtenticker.
- Neue simulierte, plausible Transfergeruechte erhalten einen verlinkten
  Vollbericht. Kontakt, Angebot, Verhandlung, Einigung und Abschluss werden
  ausschliesslich aus echten Transferereignissen erzeugt.
- Der Bereich `Transfers` zeigt nur abgeschlossene, offiziell verbuchte
  Wechsel.
- NewsScore, Story-Tiefe, Perspektive, Quellenstatus und Wiederholungsschutz
  werden pro Artikel gespeichert.
- Alte generische Kolumnen werden archiviert. Neue Kolumnen und Analysen
  verwenden gespeicherte Saisonwerte statt eines zufaelligen Vereinstextes.

## Admin

Redaktionen besitzen zusaetzlich Geruechtehaeufigkeit, Exklusivquote und
Fehlerquote. Journalisten erhalten Kolumnistenstatus, Datenfokus und
Spekulationsneigung. In den Medienzentrum-Einstellungen lassen sich Analysen,
Mindest-TransferFit und die maximale Zahl paralleler Transferstorys steuern.
