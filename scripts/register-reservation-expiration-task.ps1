param(
    [string]$TaskName = 'Bibliotheque - Expiration reservations',
    [int]$IntervalMinutes = 1
)

$ErrorActionPreference = 'Stop'

$projectDir = Split-Path -Parent $PSScriptRoot
$runner = Join-Path $PSScriptRoot 'run-reservations-expire.ps1'
$powershell = (Get-Command powershell.exe -ErrorAction Stop).Source

if ($IntervalMinutes -lt 1) {
    throw 'IntervalMinutes doit être supérieur ou égal à 1.'
}

if (-not (Test-Path $runner)) {
    throw "Script introuvable : $runner"
}

$action = New-ScheduledTaskAction `
    -Execute $powershell `
    -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$runner`"" `
    -WorkingDirectory $projectDir

$trigger = New-ScheduledTaskTrigger `
    -Once `
    -At (Get-Date).AddMinutes(1) `
    -RepetitionInterval (New-TimeSpan -Minutes $IntervalMinutes) `
    -RepetitionDuration ([TimeSpan]::MaxValue)

$settings = New-ScheduledTaskSettingsSet `
    -MultipleInstances IgnoreNew `
    -StartWhenAvailable `
    -AllowStartIfOnBatteries `
    -DontStopIfGoingOnBatteries `
    -ExecutionTimeLimit (New-TimeSpan -Minutes 5)

Register-ScheduledTask `
    -TaskName $TaskName `
    -Action $action `
    -Trigger $trigger `
    -Settings $settings `
    -Description "Expire toutes les minutes les réservations confirmées arrivées à échéance." `
    -Force | Out-Null

Write-Host "Tâche planifiée '$TaskName' enregistrée (toutes les $IntervalMinutes minute(s))."
Write-Host "Journal : $(Join-Path $projectDir 'var\log\reservations-expire.log')"
Write-Host "ATTENTION : la tâche utilise l'environnement Symfony par défaut (base bb)."
Write-Host "Ne l'activer qu'après accord explicite sur la base ciblée."
