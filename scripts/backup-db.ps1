# Dumps the production MySQL on Railway into backups\ (git-ignored: it holds people's emails and LINE IDs).
#
# Needs XAMPP (for mysqldump) and a connection URL to the Railway MySQL. Preferred, keeps the
# database private: Railway CLI tunnel (npm i -g @railway/cli, railway login, railway link), then in
# one terminal leave running
#   railway connect MySQL --tunnel-only
# and copy the connection URL it prints (points at localhost). Fallback: MySQL -> Settings ->
# Networking -> Add Public Access, use MYSQL_PUBLIC_URL from Variables, remove public access after.
# Never commit or paste the URL: it contains the password.
#
# Usage (PowerShell, second terminal, from the repo root):
#   $env:MYSQL_PUBLIC_URL = "mysql://root:...@localhost:PORT/railway"
#   .\scripts\backup-db.ps1
#
# Restore into a database (overwrites the tables in the dump):
#   C:\xampp\mysql\bin\mysql.exe -h HOST -P PORT -u root -p railway < backups\team-finder-....sql

param(
    [string]$Url = $env:MYSQL_PUBLIC_URL,
    [string]$MysqlDump = "C:\xampp\mysql\bin\mysqldump.exe"
)
$ErrorActionPreference = "Stop"

if (-not $Url) { throw "Set MYSQL_PUBLIC_URL first (Railway -> MySQL -> Variables -> MYSQL_PUBLIC_URL)." }
if (-not (Test-Path $MysqlDump)) { throw "mysqldump not found at $MysqlDump (install XAMPP or pass -MysqlDump)." }

$uri = [Uri]$Url
$user, $pass = $uri.UserInfo.Split(":", 2)
$database = $uri.AbsolutePath.TrimStart("/")
$dir = Join-Path $PSScriptRoot "..\backups"
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$file = Join-Path $dir ("team-finder-{0}.sql" -f (Get-Date -Format "yyyyMMdd-HHmm"))

# The password goes through the environment, not the command line, so it does not show up in process lists.
$env:MYSQL_PWD = [Uri]::UnescapeDataString($pass)
try {
    & $MysqlDump --host=$($uri.Host) --port=$($uri.Port) --user=$([Uri]::UnescapeDataString($user)) `
        --single-transaction --no-tablespaces --default-character-set=utf8mb4 `
        --result-file=$file $database
    if ($LASTEXITCODE -ne 0) { throw "mysqldump failed (exit $LASTEXITCODE)." }
} finally {
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
}

$size = [math]::Round((Get-Item $file).Length / 1KB, 1)
Write-Host "Backup written: $file ($size KB)"
