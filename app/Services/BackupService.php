<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

class BackupService
{
    public function directory(): string
    {
        $dir = storage_path('app/backups');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Daftar file cadangan yang tersedia di storage/app/backups (urut terbaru).
     *
     * @return array<int, array{name: string, size: int, size_human: string, created_at: string}>
     */
    public function listBackups(): array
    {
        $dir = $this->directory();
        $files = glob($dir . DIRECTORY_SEPARATOR . 'backup-*.{sql,zip}', GLOB_BRACE) ?: [];
        $items = [];

        foreach ($files as $path) {
            if (!is_file($path)) {
                continue;
            }
            $size = (int) filesize($path);
            $items[] = [
                'name'       => basename($path),
                'size'       => $size,
                'size_human' => $this->formatBytes($size),
                'created_at' => date('d/m/Y H:i:s', (int) filemtime($path)),
                'mtime'      => (int) filemtime($path),
            ];
        }

        usort($items, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);

        return $items;
    }

    /**
     * Buat cadangan database (dan ringkasan arsip) ke storage/app/backups/.
     *
     * @return array{name: string, path: string, size: int}
     */
    public function createBackup(): array
    {
        $dir = $this->directory();
        $timestamp = now()->format('Ymd_His');
        $sqlPath = $dir . DIRECTORY_SEPARATOR . "backup-{$timestamp}.sql";

        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $dbPath = DB::connection()->getDatabaseName();
            if ($dbPath === ':memory:' || !is_file($dbPath)) {
                file_put_contents($sqlPath, "-- SQLite in-memory backup snapshot\n-- Generated at: " . now()->toIso8601String() . "\n");
            } else {
                $this->dumpViaPdo($sqlPath);
            }
        } elseif ($driver === 'mysql') {
            $dumped = $this->tryMysqlDump($sqlPath);
            if (!$dumped) {
                $this->dumpViaPdo($sqlPath);
            }
        } else {
            $this->dumpViaPdo($sqlPath);
        }

        // Bungkus ke ZIP bila ZipArchive tersedia untuk menghemat ruang
        if (class_exists(ZipArchive::class)) {
            $zipPath = $dir . DIRECTORY_SEPARATOR . "backup-{$timestamp}.zip";
            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $zip->addFile($sqlPath, basename($sqlPath));
                $zip->addFromString('README.txt', "E-Library Database Backup\nCreated: " . now()->toDateTimeString() . "\nDriver: {$driver}\n");
                $zip->close();
                @unlink($sqlPath);

                return [
                    'name' => basename($zipPath),
                    'path' => $zipPath,
                    'size' => (int) filesize($zipPath),
                ];
            }
        }

        return [
            'name' => basename($sqlPath),
            'path' => $sqlPath,
            'size' => (int) filesize($sqlPath),
        ];
    }

    public function resolveSafePath(string $filename): string
    {
        $clean = basename($filename);
        if (!preg_match('/^backup-[0-9]{8}_[0-9]{6}\.(sql|zip)$/', $clean)) {
            throw new RuntimeException('Nama file cadangan tidak valid.');
        }

        $full = $this->directory() . DIRECTORY_SEPARATOR . $clean;
        if (!is_file($full)) {
            throw new RuntimeException('File cadangan tidak ditemukan.');
        }

        return $full;
    }

    public function deleteBackup(string $filename): void
    {
        $full = $this->resolveSafePath($filename);
        if (!@unlink($full)) {
            throw new RuntimeException('Gagal menghapus file cadangan.');
        }
    }

    protected function tryMysqlDump(string $outputPath): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }

        $cfg = config('database.connections.' . config('database.default'));
        $host = $cfg['host'] ?? '127.0.0.1';
        $port = $cfg['port'] ?? '3306';
        $db   = $cfg['database'] ?? '';
        $user = $cfg['username'] ?? '';
        $pass = $cfg['password'] ?? '';

        if ($db === '' || $user === '') {
            return false;
        }

        $cmd = [
            'mysqldump',
            '--single-transaction',
            '--routines',
            '--triggers',
            '-h', (string) $host,
            '-P', (string) $port,
            '-u', (string) $user,
            $db,
        ];

        $env = $_ENV;
        if ($pass !== '') {
            $env['MYSQL_PWD'] = (string) $pass;
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $outputPath, 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes, null, $env);
        if (!is_resource($proc)) {
            return false;
        }

        fclose($pipes[0]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        if ($exitCode !== 0 || !is_file($outputPath) || filesize($outputPath) === 0) {
            @unlink($outputPath);
            return false;
        }

        return true;
    }

    protected function dumpViaPdo(string $outputPath): void
    {
        $pdo = DB::connection()->getPdo();
        $driver = DB::connection()->getDriverName();

        $handle = fopen($outputPath, 'w');
        if ($handle === false) {
            throw new RuntimeException('Tidak dapat menulis file cadangan di storage/app/backups.');
        }

        fwrite($handle, "-- E-Library Pure-PHP SQL Backup\n");
        fwrite($handle, '-- Generated: ' . now()->toDateTimeString() . "\n\n");

        if ($driver === 'mysql') {
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=0;\n\n");
            $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($driver === 'sqlite') {
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll(PDO::FETCH_COLUMN);
        } else {
            $tables = [];
        }

        foreach ($tables as $table) {
            $rows = $pdo->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) {
                continue;
            }

            $cols = array_keys($rows[0]);
            $colList = implode('`, `', $cols);

            fwrite($handle, "-- Table: {$table}\n");
            foreach (array_chunk($rows, 200) as $chunk) {
                $valuesSql = [];
                foreach ($chunk as $row) {
                    $vals = array_map(function ($v) use ($pdo) {
                        if ($v === null) {
                            return 'NULL';
                        }
                        return $pdo->quote((string) $v);
                    }, array_values($row));
                    $valuesSql[] = '(' . implode(', ', $vals) . ')';
                }
                fwrite($handle, "INSERT INTO `{$table}` (`{$colList}`) VALUES\n" . implode(",\n", $valuesSql) . ";\n");
            }
            fwrite($handle, "\n");
        }

        if ($driver === 'mysql') {
            fwrite($handle, "SET FOREIGN_KEY_CHECKS=1;\n");
        }

        fclose($handle);
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }
        return round($bytes / 1048576, 2) . ' MB';
    }
}
