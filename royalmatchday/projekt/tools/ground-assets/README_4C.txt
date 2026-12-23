Blueprint FM – Schritt 4c: automatische Kandidatenbewertung und Referenzdownload

Aus dem Ordner projekt/tools/ground-assets in PowerShell starten:
  .\START_4C.ps1

Oder zunächst ohne Download testen:
  ..\ground-regional\.venv\Scripts\python.exe .\reference_prepare.py

Ergebnisse:
- reference-review.json: bewertete Kandidaten, Alternativen, Quellen, Lizenz, Prüfstatus
- references/: heruntergeladene Bilder (nur mit --download)

WICHTIG: Automatische Bewertung ersetzt keine Prüfung von Motiv, Bildrechten und Architektur.
Die heruntergeladenen Fotos sind KEINE fertigen 2,5D-Assets und werden NICHT automatisch
als Originalarchitektur gekennzeichnet. Generierung via Bild-API bleibt optional und
kostenpflichtig; es wird kein API-Schlüssel benötigt oder verwendet.

Für die nächste Stufe (4d) wird der PHP-Asset-Import/Renderer benötigt.
