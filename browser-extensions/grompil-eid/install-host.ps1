param(
    [Parameter(Mandatory = $true)]
    [ValidatePattern('^[a-p]{32}$')]
    [string]$ExtensionId
)

$ErrorActionPreference = 'Stop'
$hostDirectory = Join-Path $PSScriptRoot 'native-host'
$source = Join-Path $hostDirectory 'Program.cs'
$executable = Join-Path $hostDirectory 'GrompilEidNativeHost.x86.exe'
$manifest = Join-Path $hostDirectory 'com.grompil.eid_bridge.json'
$compilerCandidates = @(
    (Join-Path $env:WINDIR 'Microsoft.NET\Framework64\v4.0.30319\csc.exe'),
    (Join-Path $env:WINDIR 'Microsoft.NET\Framework\v4.0.30319\csc.exe')
)
$compiler = $compilerCandidates | Where-Object { Test-Path -LiteralPath $_ } | Select-Object -First 1
if (-not $compiler) { throw 'De .NET Framework C# compiler ontbreekt. Installeer de Belgische eID-middleware of .NET Framework 4.8 Developer Pack.' }

& $compiler /nologo /target:exe /platform:x86 /optimize+ /reference:System.Web.Extensions.dll "/out:$executable" $source
if ($LASTEXITCODE -ne 0) { throw 'Compileren van de lokale eID-host is mislukt.' }

$nativeManifest = [ordered]@{
    name = 'com.grompil.eid_bridge'
    description = 'gromPil local Belgian eID bridge'
    path = $executable
    type = 'stdio'
    allowed_origins = @("chrome-extension://$ExtensionId/")
}
$manifestJson = $nativeManifest | ConvertTo-Json -Depth 4
[System.IO.File]::WriteAllText($manifest, $manifestJson, [System.Text.UTF8Encoding]::new($false))

$registryPaths = @(
    'HKCU:\Software\Google\Chrome\NativeMessagingHosts\com.grompil.eid_bridge',
    'HKCU:\Software\Microsoft\Edge\NativeMessagingHosts\com.grompil.eid_bridge',
    'HKCU:\Software\Vivaldi\NativeMessagingHosts\com.grompil.eid_bridge'
)
foreach ($registryPath in $registryPaths) {
    New-Item -Path $registryPath -Force | Out-Null
    Set-Item -Path $registryPath -Value $manifest
}
Write-Host 'De lokale eID-host is geïnstalleerd voor Chrome, Edge en Vivaldi.'
Write-Host 'Herstart de browser volledig en open het afleverscherm op gromPil. De host wacht daar op een eID-kaart.'
