$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $MyInvocation.MyCommand.Path
$python = Join-Path $root '..\ground-regional\.venv\Scripts\python.exe'
if (-not (Test-Path $python)) { throw "Python-Umgebung nicht gefunden: $python" }
& $python (Join-Path $root 'prepare_4g.py')
if ($LASTEXITCODE -ne 0) { throw "Schritt 4g fehlgeschlagen (Exit $LASTEXITCODE)" }
