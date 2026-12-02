# Exécute l'expiration automatique des réservations et journalise la sortie.
# Appelé par la tâche planifiée Windows (voir docs/reservation-expiration.md).

$ErrorActionPreference = 'Stop'

$projectDir = Split-Path -Parent $PSScriptRoot
Set-Location $projectDir

$php = (Get-Command php -ErrorAction Stop).Source
$logDir = Join-Path $projectDir 'var\log'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$logFile = Join-Path $logDir 'reservations-expire.log'

& $php bin/console app:reservations:expire --no-interaction *>> $logFile
exit $LASTEXITCODE
