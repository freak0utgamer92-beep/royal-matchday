$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$python = '..\ground-regional\.venv\Scripts\python.exe'
if (!(Test-Path $python)) { throw 'Python-Umgebung im Ordner ground-regional nicht gefunden.' }
& $python .\reference_prepare.py --input .\reference-candidates.json --download
if ($LASTEXITCODE -ne 0) { throw 'Referenzvorbereitung fehlgeschlagen.' }
Write-Host 'Fertig. Bitte reference-review.json pruefen; heruntergeladene Fotos sind noch NICHT freigegeben.'
