$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$python = '..\ground-regional\.venv\Scripts\python.exe'
if (!(Test-Path $python)) { throw 'Python-Umgebung im Ordner ground-regional nicht gefunden.' }
& $python .\prepare_4f.py --preflight .\output\asset-preflight-4e.json --out .\output
if ($LASTEXITCODE -ne 0) { throw 'Schritt 4f fehlgeschlagen.' }
Start-Process (Resolve-Path '.\output\architecture-review-4f.html')
Write-Host 'Prüfseite geöffnet. Nach der Prüfung Entscheidungen als JSON herunterladen.'
