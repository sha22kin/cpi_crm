# Builds the cPanel upload package:
#   deploy\out\cpi-crm-production.zip   (app incl. vendor, ready-made .env)
#   deploy\out\database.sql             (empty database: import with phpMyAdmin)
#   deploy\out\SETUP-CODE.txt           (one-time code for https://your-domain/setup)
#
# Run from the project folder (XAMPP MySQL must be running):
#   powershell -ExecutionPolicy Bypass -File deploy\build-package.ps1

$ErrorActionPreference = 'Stop'
$root   = Split-Path -Parent $PSScriptRoot
$outDir = Join-Path $PSScriptRoot 'out'
$stage  = Join-Path $outDir 'cpi-crm'
$php    = 'C:\xampp\php\php.exe'
$mysql  = 'C:\xampp\mysql\bin\mysql.exe'
$dump   = 'C:\xampp\mysql\bin\mysqldump.exe'
$tmpDb  = 'cpi_crm_build_' + (Get-Random -Maximum 99999)

function New-Secret([int]$bytes) {
    $b = New-Object byte[] $bytes
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($b)
    return $b
}

Write-Host '1/6 Copying application files...'
if (Test-Path $outDir) { Remove-Item $outDir -Recurse -Force }
New-Item -ItemType Directory -Force $stage | Out-Null
$excludeDirs  = @('vendor', 'node_modules', '.git', 'tests', 'deploy', '.idea', '.vscode')
$excludeFiles = @('.env', '.env.backup', '.phpunit.result.cache', 'phpunit.xml', 'start-cpi.bat', '*.log')
robocopy $root $stage /E /NFL /NDL /NJH /NJS /NP /XD $excludeDirs /XF $excludeFiles | Out-Null
if ($LASTEXITCODE -ge 8) { throw "robocopy failed ($LASTEXITCODE)" }
# empty runtime folders (keep their .gitignore so the structure exists)
foreach ($d in 'storage\logs', 'storage\app\backups', 'storage\framework\sessions', 'storage\framework\views', 'storage\framework\cache\data') {
    $p = Join-Path $stage $d
    if (Test-Path $p) { Get-ChildItem $p -File | Where-Object Name -ne '.gitignore' | Remove-Item -Force }
}
Get-ChildItem (Join-Path $stage 'bootstrap\cache') -Filter *.php -ErrorAction SilentlyContinue | Remove-Item -Force

Write-Host '2/6 Installing production PHP packages (composer --no-dev)...'
& composer install --working-dir="$stage" --no-dev --optimize-autoloader --no-interaction --no-progress --quiet
if ($LASTEXITCODE -ne 0) { throw 'composer install failed' }

Write-Host '3/6 Writing .env with a new APP_KEY and setup code...'
$appKey    = 'base64:' + [Convert]::ToBase64String((New-Secret 32))
$setupCode = ([Convert]::ToBase64String((New-Secret 18)) -replace '[+/=]', 'x')
$envText = Get-Content (Join-Path $root '.env.production.example') -Raw
$envText = $envText -replace '(?m)^APP_KEY=.*$', "APP_KEY=$appKey"
$envText = $envText -replace '(?m)^CRM_SETUP_TOKEN=.*$', "CRM_SETUP_TOKEN=$setupCode"
[System.IO.File]::WriteAllText((Join-Path $stage '.env'), $envText, (New-Object System.Text.UTF8Encoding $false))

Write-Host '4/6 Adding HTTPS redirect to public\.htaccess...'
$ht = Join-Path $stage 'public\.htaccess'
$htText = Get-Content $ht -Raw
$https = @"
    # Always use HTTPS (cPanel AutoSSL / Let's Encrypt)
    RewriteCond %{HTTPS} !=on
    RewriteCond %{HTTP:X-Forwarded-Proto} !https
    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

    # Handle Authorization Header
"@
$htText = $htText.Replace("    # Handle Authorization Header`n", $https + "`n").Replace("    # Handle Authorization Header`r`n", $https + "`r`n")
[System.IO.File]::WriteAllText($ht, $htText, (New-Object System.Text.UTF8Encoding $false))

# index.php for hosts where the domain must stay on public_html (see DEPLOY.md, option B)
$idx = (Get-Content (Join-Path $stage 'public\index.php') -Raw) -replace "__DIR__\.'/\.\./", "__DIR__.'/../cpi-crm/"
[System.IO.File]::WriteAllText((Join-Path $stage 'cpanel-public_html-index.php'), $idx, (New-Object System.Text.UTF8Encoding $false))

Write-Host '5/6 Creating empty database.sql from the migrations...'
& $mysql -u root -e "CREATE DATABASE $tmpDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
try {
    $env:DB_DATABASE = $tmpDb; $env:DB_USERNAME = 'root'; $env:DB_PASSWORD = ''; $env:DB_HOST = '127.0.0.1'
    & $php (Join-Path $stage 'artisan') migrate --force --no-interaction | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'migrate failed' }
    & $dump -u root --skip-comments --no-tablespaces --skip-add-locks --single-transaction --result-file="$outDir\database.sql" $tmpDb
    if ($LASTEXITCODE -ne 0) { throw 'mysqldump failed' }
} finally {
    Remove-Item Env:DB_DATABASE, Env:DB_USERNAME, Env:DB_PASSWORD, Env:DB_HOST -ErrorAction SilentlyContinue
    & $mysql -u root -e "DROP DATABASE IF EXISTS $tmpDb;"
}

Write-Host '6/6 Zipping...'
Add-Type -AssemblyName System.IO.Compression.FileSystem
$zip = Join-Path $outDir 'cpi-crm-production.zip'
[System.IO.Compression.ZipFile]::CreateFromDirectory($stage, $zip, [System.IO.Compression.CompressionLevel]::Optimal, $true)
Set-Content -Path (Join-Path $outDir 'SETUP-CODE.txt') -Value "One-time setup code for https://YOUR-DOMAIN/setup :`r`n$setupCode`r`n`r`n(Also stored as CRM_SETUP_TOKEN in the .env inside the zip.)" -Encoding UTF8

$size = '{0:N1} MB' -f ((Get-Item $zip).Length / 1MB)
Write-Host ''
Write-Host "Done:"
Write-Host "  $zip  ($size)"
Write-Host "  $outDir\database.sql"
Write-Host "  $outDir\SETUP-CODE.txt"
