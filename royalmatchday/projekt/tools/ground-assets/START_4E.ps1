$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$python = '..\ground-regional\.venv\Scripts\python.exe'
if (!(Test-Path $python)) { throw 'Python-Umgebung im Ordner ground-regional nicht gefunden.' }
& $python .\repair_4e.py --review .\reference-review-4d-vorschlag.json --report .\output\reference-repair-4e.json
if ($LASTEXITCODE -ne 0) { throw 'Referenzreparatur fehlgeschlagen.' }
& $python .\prepare_4d.py --review .\output\reference-review-4e.json --output .\output\asset-preflight-4e.json
if ($LASTEXITCODE -ne 0) { throw 'Preflight nach Referenzreparatur fehlgeschlagen.' }
Write-Host 'Fertig: output\reference-repair-4e.json und output\asset-preflight-4e.json'
Write-Host 'Keine automatische Architekturfreigabe oder kostenpflichtige Bildgenerierung.'
