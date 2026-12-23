FTG KI-Transferbewertung 2.0
============================

Upload:
- Die Ordner classes und install in das Websoccer-Hauptverzeichnis kopieren.
- Anschliessend im AdminCenter die Datenbank-Migration 202609170005 ausfuehren.

Die Migration veraendert keine bestehenden Marktwerte, Transfers, Gebote oder Budgets.
Sie legt ausschliesslich das Protokoll ai_transfer_valuation_log an.

Neue Bewertung:
- oeffentlicher Marktwert bleibt unveraendert
- interner erwarteter Transferwert als Korridor
- kaeuferbezogenes Pain Limit
- Faktoren: positionsabhaengiges Alter, Potenzialabstand, aktuelle Staerke,
  Entwicklungstempo, Position, Vertrag, Transferliste, Nachfrage,
  Verkaeuferfinanzen, Bedarf und KI-Profil
- Protokollierung nur bei tatsaechlich erzeugten KI-Geboten
- variabler KI-zu-KI-Marktrhythmus: 25 % Ruhetage, meistens 1-2 Abschluesse,
  3 Abschluesse selten und 4 nur als Ausnahme; offene Verhandlungen bleiben erhalten
