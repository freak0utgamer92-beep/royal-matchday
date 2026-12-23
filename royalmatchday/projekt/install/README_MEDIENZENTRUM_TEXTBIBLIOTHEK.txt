Football to Glory - Medienzentrum 3.0 Textbibliothek

Dieses Update erweitert ein bereits installiertes Medienzentrum 3.0 um 1.020
datengebundene Textvarianten:

- 180 Transfergeruechte
- 480 Transferbestaetigungen, davon 300 aus dem Langartikel-Paket
- 180 Kolumnen
- 180 Analysen

Installation

1. Den Inhalt dieses Updatepakets in das Projektverzeichnis hochladen und
   bestehende Dateien ersetzen. Die Textbibliothek liegt bewusst auch unter
   modules/media_center/data, damit sie auf Produktionsservern nicht vom
   Installationsordner abhängig ist.
2. Im Adminbereich Migrationen die Migration
   "Medienzentrum 3.0 Textbibliothek" (202608260002) ausfuehren.
3. Den Konfigurationscache leeren oder neu aufbauen, falls dies im Adminbereich
   angeboten wird.

Faktenbindung und Trigger

- Geruechte verwenden ausschliesslich die Medienphasen Beobachtung und
  Medieninteresse. Sie koennen eine plausible Einschätzung enthalten, aber kein
  Angebot, keine Verhandlung und keine Einigung behaupten.
- Kontakt, Angebot, Verhandlung und Einigung werden ausschliesslich durch einen
  echten Vorgang im Transfersystem ausgeloest.
- Transferbestaetigungen werden ausschliesslich nach transfer.completed
  erzeugt. Herkunftsverein, Zielverein, Ablöse, Leihbedingungen,
  Leistungswerte und Positionskonkurrenz stammen aus der Spielwelt.
- Fehlt ein benoetigter Wert, wird der dazugehoerige Absatz ausgelassen. Die
  Redaktion erfindet keine Zitate, Vertragslaufzeiten, Angebote oder
  Karrierewerte.
- Kolumnen nutzen eine These, konkrete Saisonwerte, ein Gegenargument und eine
  Schlussfolgerung. Analysen bleiben an gespeicherte Leistungsdaten gebunden.

Das Paket archiviert keine bestehenden Artikel. Neue Artikel verwenden die
Textbibliothek automatisch, sobald ein passender Ausloeser entsteht.
