$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$python = '..\ground-regional\.venv\Scripts\python.exe'
if (!(Test-Path $python)) { throw 'Python-Umgebung im Ordner ground-regional nicht gefunden.' }
& $python .\prepare_4d.py --review .\reference-review-4d-vorschlag.json --output .\output\asset-preflight.json
if ($LASTEXITCODE -ne 0) { throw 'Schritt 4d fehlgeschlagen.' }
Write-Host 'Fertig: output\asset-preflight.json. Keine automatische Freigabe oder kostenpflichtige Generierung.'
