$ErrorActionPreference = 'Stop'
foreach ($registryPath in @(
    'HKCU:\Software\Google\Chrome\NativeMessagingHosts\com.grompil.eid_bridge',
    'HKCU:\Software\Microsoft\Edge\NativeMessagingHosts\com.grompil.eid_bridge',
    'HKCU:\Software\Vivaldi\NativeMessagingHosts\com.grompil.eid_bridge'
)) {
    if (Test-Path -LiteralPath $registryPath) { Remove-Item -LiteralPath $registryPath -Force }
}
Write-Host 'De lokale eID-hostregistraties zijn verwijderd.'
