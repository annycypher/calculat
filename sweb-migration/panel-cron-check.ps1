# panel-cron-check.ps1 - read-only check of the SpaceWeb panel cron task.
# Uses panel-api.ps1 (deploy.env PASS). Does not modify the task.
# Accepts the legacy command and the G4 variant-A wrapper command.
$ErrorActionPreference = 'Stop'
. (Join-Path $PSScriptRoot 'panel-api.ps1')

$ctx = Connect-Panel
$r = Invoke-PanelApi $ctx '/vh/cron' 'getTasks' @{}
$tasks = @($r.result)
$cronTasks = @($tasks | Where-Object {
    ([string]$_.task -like '*calc-doc-wp-cron*') -or ([string]$_.comment -like '*calc-doc-wp-cron*')
})
$task = $cronTasks | Select-Object -First 1

$fail = New-Object System.Collections.Generic.List[string]
if ($cronTasks.Count -ne 1) { $fail.Add('TASK_MATCH_COUNT=' + $cronTasks.Count) }
if (-not $task) {
    $fail.Add('TASK_MISSING')
} else {
    if ([string]$task.is_enabled -notin @('True', '1', 'true')) { $fail.Add('TASK_DISABLED') }
    if ([string]$task.is_notification_enabled -notin @('False', '0', 'false')) { $fail.Add('NOTIFICATION_ENABLED') }
    if ([string]$task.minute -ne '*/5') { $fail.Add('MINUTE_MISMATCH') }
    foreach ($f in @('hour', 'day', 'month', 'weekday')) {
        if ([string]$task.$f -ne '*') { $fail.Add('FIELD_' + $f.ToUpper() + '_MISMATCH') }
    }
    $cmd = [string]$task.command
    $legacyOk = $true
    foreach ($needle in @('/usr/bin/php8.2', '/home/n/novidesiru/wp-cli.phar', '--path=/home/n/novidesiru/public_html', 'cron event run --due-now')) {
        if (-not $cmd.Contains($needle)) { $legacyOk = $false }
    }
    $wrapperOk = $cmd.Contains('/home/n/novidesiru/calcdoc-cron-driver.sh')
    if (-not ($legacyOk -or $wrapperOk)) { $fail.Add('CMD_UNRECOGNIZED') }
    $commandMode = if ($wrapperOk) { 'wrapper' } else { 'legacy' }
}

Write-Output '== panel cron =='
Write-Output ('task_count=' + $tasks.Count)
Write-Output ('matched_tasks=' + $cronTasks.Count)
if ($task) {
    Write-Output ('task=' + $task.task)
    Write-Output ('comment=' + $task.comment)
    Write-Output ('minute=' + $task.minute)
    Write-Output ('hour=' + $task.hour)
    Write-Output ('day=' + $task.day)
    Write-Output ('month=' + $task.month)
    Write-Output ('weekday=' + $task.weekday)
    Write-Output ('is_enabled=' + $task.is_enabled)
    Write-Output ('is_notification_enabled=' + $task.is_notification_enabled)
    Write-Output ('command=' + $task.command)
    Write-Output ('command_mode=' + $commandMode)
}
Write-Output 'last_run=not_exposed_by_api'

if ($fail.Count -eq 0) {
    Write-Output 'PANEL_CRON_OK'
    exit 0
}
Write-Output ('PANEL_CRON_FAIL: ' + ($fail -join ', '))
exit 2
