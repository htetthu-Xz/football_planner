param([ValidateSet('start','stop','status','disable')][string]$Action = 'start')
$ErrorActionPreference = 'Stop'
Set-Location (Split-Path -Parent $PSScriptRoot)
$profile = Join-Path (Get-Location) 'storage/app/private/reverb-local-tls.json'
$pidFile = Join-Path (Get-Location) 'storage/app/private/reverb-local.pid'
$listener = Get-NetTCPConnection -State Listen -LocalPort 8080 -ErrorAction SilentlyContinue
$owned = $null
if (Test-Path $pidFile) {
    $recordedPid = [int](Get-Content $pidFile -Raw)
    $owned = Get-CimInstance Win32_Process -Filter "ProcessId=$recordedPid" -ErrorAction SilentlyContinue
    if ($owned -and ($owned.CommandLine -notlike '*artisan*reverb:start*' -or $owned.CommandLine -notlike '*football_planner*')) {
        throw 'Recorded PID is not this project Reverb process. Inspect it manually.'
    }
}
if ($Action -eq 'status') {
    Write-Output "TLS profile enabled: $(Test-Path $profile); owned process: $([bool]$owned); listener: $([bool]$listener)"
    return
}
if ($Action -in @('stop','disable')) {
    if ($owned) { Stop-Process -Id $owned.ProcessId }
    if (Test-Path $pidFile) { Remove-Item -LiteralPath $pidFile }
    if ($Action -eq 'disable' -and (Test-Path $profile)) { Remove-Item -LiteralPath $profile }
    return
}
if ($owned -and $listener.OwningProcess -contains $owned.ProcessId) { Write-Output 'Project Reverb already running.'; return }
if ($listener) { throw 'Port 8080 already in use; no process was stopped.' }
if (Test-Path 'bootstrap/cache/config.php') { throw 'Clear the project configuration cache deliberately before enabling local runtime.' }
$settings = Get-Content '.env' | Where-Object { $_ -match '^(APP_ENV|REVERB_HOST|REVERB_PORT|REVERB_SCHEME|REVERB_PUBLIC_PORT|REVERB_PUBLIC_SCHEME)=' }
foreach ($required in @('APP_ENV=local','REVERB_HOST=127.0.0.1','REVERB_PORT=8080','REVERB_SCHEME=http','REVERB_PUBLIC_PORT=8080','REVERB_PUBLIC_SCHEME=http')) {
    if ($settings -notcontains $required) { throw "This local helper requires $required; existing configuration was not modified." }
}
$php = (Get-Command php.exe).Source
$caBundle = ((& $php -i | Select-String '^curl.cainfo =>' | Select-Object -First 1).Line -split ' => ')[1].Trim()
$sslFolder = Split-Path -Parent $caBundle
$certificate = Join-Path $sslFolder 'laragon.crt'
$privateKey = Join-Path $sslFolder 'laragon.key'
if (!(Test-Path $certificate) -or !(Test-Path $privateKey)) { throw 'Existing Laragon certificate/key could not be located.' }
$previousProfile = Test-Path $profile
if (!$previousProfile) {
    $utf = New-Object System.Text.UTF8Encoding($false)
    [IO.File]::WriteAllText($profile, (ConvertTo-Json @{certificate=$certificate; private_key=$privateKey} -Compress), $utf)
}
$artisan = Join-Path (Get-Location) 'artisan'
try {
    $process = Start-Process -FilePath $php -ArgumentList ('"' + $artisan + '" reverb:start --host=127.0.0.1 --port=8080') -WorkingDirectory (Get-Location) -WindowStyle Hidden -PassThru -RedirectStandardOutput 'storage/logs/reverb-local-tls.out.log' -RedirectStandardError 'storage/logs/reverb-local-tls.err.log'
    Set-Content -LiteralPath $pidFile -Value $process.Id
    for ($i=0; $i -lt 30; $i++) {
        Start-Sleep -Milliseconds 300
        $actual = Get-NetTCPConnection -State Listen -LocalPort 8080 -ErrorAction SilentlyContinue
        if ($actual.OwningProcess -contains $process.Id) { Write-Output 'Project Reverb listening on 127.0.0.1:8080 (TLS).'; return }
        $process.Refresh()
        if ($process.HasExited) { throw 'Reverb exited during startup.' }
    }
    throw 'Reverb start timed out.'
} catch {
    if ($process -and !$process.HasExited) { Stop-Process -Id $process.Id }
    if (Test-Path $pidFile) { Remove-Item -LiteralPath $pidFile }
    if (!$previousProfile -and (Test-Path $profile)) { Remove-Item -LiteralPath $profile }
    throw
}
