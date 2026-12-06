param(
    [Parameter(Mandatory)]
    [string]$Path
)

$ErrorActionPreference = 'Stop'
$utf8 = [System.Text.UTF8Encoding]::new($false, $true)
$content = $utf8.GetString([System.IO.File]::ReadAllBytes($Path))
$versions = [regex]::Matches($content, '(?m)^[ \t]*version=''[0-9]+\.[0-9]+\.(?<patch>[0-9]+)''[ \t]*\r?$')
if ($versions.Count -ne 1) {
    throw "Expected exactly one version='major.minor.patch' assignment in $Path."
}

$patch = $versions[0].Groups['patch']
$nextPatch = ([long]$patch.Value + 1).ToString([System.Globalization.CultureInfo]::InvariantCulture)
$updated = $content.Remove($patch.Index, $patch.Length).Insert($patch.Index, $nextPatch)
[System.IO.File]::WriteAllBytes($Path, $utf8.GetBytes($updated))
