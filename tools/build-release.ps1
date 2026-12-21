param(
    [string]$SourceRoot = (Join-Path (Split-Path -Parent $PSScriptRoot) 'src'),
    [string]$OutputDirectory = (Split-Path -Parent $PSScriptRoot)
)

$ErrorActionPreference = 'Stop'
$SourceRoot = (Resolve-Path -LiteralPath $SourceRoot).Path
$OutputDirectory = (Resolve-Path -LiteralPath $OutputDirectory).Path
$bootstrap = Join-Path $SourceRoot 'free-shipping-and-progressbar-pro.php'
$header = [System.IO.File]::ReadAllText($bootstrap)
$match = [regex]::Match($header, '(?m)^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)')
if (-not $match.Success) { throw 'Plugin version header not found.' }
$version = $match.Groups[1].Value

$phpFiles = @(Get-ChildItem -LiteralPath $SourceRoot -Recurse -File -Filter '*.php')
foreach ($file in $phpFiles) {
    & php -l $file.FullName
    if ($LASTEXITCODE -ne 0) { throw "PHP lint failed: $($file.FullName)" }
}
foreach ($test in @('structure-check.php', 'architecture-regression.php', 'asset-order.php', 'negative-checks.php', 'pro-rata-shipping-vat-test.php')) {
    & php (Join-Path $SourceRoot ('tests\' + $test))
    if ($LASTEXITCODE -ne 0) { throw "Test failed: $test" }
}
if (Get-Command node -ErrorAction SilentlyContinue) {
    & node (Join-Path $SourceRoot 'tests\js-load-order.js')
    if ($LASTEXITCODE -ne 0) { throw 'Test failed: js-load-order.js' }
    & node (Join-Path $SourceRoot 'tests\js-scheduler.js')
    if ($LASTEXITCODE -ne 0) { throw 'Test failed: js-scheduler.js' }
} else {
    Write-Warning 'Node.js not found; JS load-order and scheduler tests skipped.'
}

Add-Type -AssemblyName System.IO.Compression.FileSystem
$name = "free-shipping-and-progressbar-pro-$version.zip"
$destination = Join-Path $OutputDirectory $name
$temporary = Join-Path $OutputDirectory ($name + '.' + [guid]::NewGuid().ToString('N') + '.building')
$prefix = 'free-shipping-and-progressbar-pro/'
$files = @(Get-ChildItem -LiteralPath $SourceRoot -Recurse -File | Sort-Object FullName)
$archive = [System.IO.Compression.ZipFile]::Open($temporary, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    foreach ($file in $files) {
        $relative = $file.FullName.Substring($SourceRoot.Length).TrimStart([char]'\', [char]'/').Replace('\', '/')
        [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
            $archive, $file.FullName, $prefix + $relative, [System.IO.Compression.CompressionLevel]::Optimal
        )
    }
} finally {
    $archive.Dispose()
}

$archive = [System.IO.Compression.ZipFile]::OpenRead($temporary)
try {
    if ($archive.Entries.Count -ne $files.Count) { throw 'Archive file count mismatch.' }
    if (-not $archive.GetEntry($prefix + 'free-shipping-and-progressbar-pro.php')) {
        throw 'WordPress plugin bootstrap missing from archive root.'
    }
    foreach ($entry in $archive.Entries) {
        if (-not $entry.FullName.StartsWith($prefix) -or $entry.FullName.Contains('\') -or
            $entry.FullName.Contains('../') -or $entry.FullName.EndsWith('.zip')) {
            throw "Invalid archive entry: $($entry.FullName)"
        }
        $relative = $entry.FullName.Substring($prefix.Length)
        $local = Join-Path $SourceRoot $relative
        if (-not (Test-Path -LiteralPath $local -PathType Leaf)) { throw 'Unexpected archive path.' }
        $stream = $entry.Open()
        $sha = [System.Security.Cryptography.SHA256]::Create()
        try {
            $archiveHash = [System.BitConverter]::ToString($sha.ComputeHash($stream)).Replace('-', '')
        } finally {
            $stream.Dispose()
            $sha.Dispose()
        }
        if ($archiveHash -ne (Get-FileHash -LiteralPath $local -Algorithm SHA256).Hash) {
            throw "Archive content mismatch: $relative"
        }
    }
} finally {
    $archive.Dispose()
}
Move-Item -LiteralPath $temporary -Destination $destination -Force
Write-Output "Verified archive: $destination"
Write-Output "Version: $version; files: $($files.Count); PHP lint: $($phpFiles.Count) files."
Get-FileHash -LiteralPath $destination -Algorithm SHA256
