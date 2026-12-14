<?php

/**
 * Dump or restore the Team Finder MySQL database with plain PHP (PDO), so it works with
 * MySQL 8/9 on Railway (caching_sha2_password) where XAMPP's MariaDB mysqldump cannot log in.
 *
 * Connection: MYSQL_PUBLIC_URL, e.g. mysql://root:PASSWORD@127.0.0.1:33061/railway
 *   Railway, keeping the database private: in another terminal leave running
 *     railway connect MySQL --tunnel-only --port 33061
 *   and take user/password/database from what it prints. Never commit or paste the URL.
 *
 * Dump (writes backups/team-finder-YYYYMMDD-HHMM.sql, git-ignored: it holds users' emails and LINE IDs):
 *   php scripts/backup-db.php
 * Restore (drops and recreates every table in the file):
 *   php scripts/backup-db.php --restore backups/team-finder-....sql --yes
 */

$url = getenv('MYSQL_PUBLIC_URL');
if (!$url) {
    fwrite(STDERR, "Set MYSQL_PUBLIC_URL first (see the top of this file).\n");
    exit(1);
}
$parts = parse_url($url);
if ($parts === false || !isset($parts['host'], $parts['user'], $parts['path'])) {
    fwrite(STDERR, "MYSQL_PUBLIC_URL must look like mysql://user:password@host:port/database\n");
    exit(1);
}
$database = ltrim($parts['path'], '/');
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $parts['host'], $parts['port'] ?? 3306, $database),
    rawurldecode($parts['user']),
    rawurldecode($parts['pass'] ?? ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS => true]
);

$restoreAt = array_search('--restore', $argv, true);
if ($restoreAt !== false) {
    $file = $argv[$restoreAt + 1] ?? '';
    if (!is_file($file)) {
        fwrite(STDERR, "Restore file not found: {$file}\n");
        exit(1);
    }
    if (!in_array('--yes', $argv, true)) {
        fwrite(STDERR, "Restore replaces every table in '{$database}'. Run again with --yes to go ahead.\n");
        exit(1);
    }
    $pdo->exec(file_get_contents($file));
    echo "Restored {$file} into {$database}\n";
    exit(0);
}

$dir = dirname(__DIR__) . '/backups';
if (!is_dir($dir)) {
    mkdir($dir, 0700, true);
}
$file = $dir . '/team-finder-' . date('Ymd-Hi') . '.sql';
$out = fopen($file, 'w');
fwrite($out, "-- Team Finder backup of {$database}, " . date('c') . "\n");
fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");

// One consistent snapshot of every table.
$pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
$tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
$total = 0;
foreach ($tables as $table) {
    $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM)[1];
    fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n");

    $rows = $pdo->query("SELECT * FROM `{$table}`", PDO::FETCH_ASSOC);
    $batch = [];
    foreach ($rows as $row) {
        $batch[] = '(' . implode(', ', array_map(
            static fn($value) => $value === null ? 'NULL' : $pdo->quote((string)$value),
            $row
        )) . ')';
        if (count($batch) === 100) {
            fwrite($out, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
            $total += 100;
            $batch = [];
        }
    }
    if ($batch !== []) {
        fwrite($out, "INSERT INTO `{$table}` VALUES\n" . implode(",\n", $batch) . ";\n");
        $total += count($batch);
    }
    fwrite($out, "\n");
}
$pdo->exec('COMMIT');
fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\n");
fclose($out);

printf("Backup written: %s (%d tables, %d rows, %.1f KB)\n", $file, count($tables), $total, filesize($file) / 1024);
