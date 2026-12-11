<?php

namespace App\Support;

use Illuminate\Encryption\Encrypter;
use PDO;
use RuntimeException;

/** CLI-only, bounded SQLite snapshots. Files and APP_KEY are deliberately excluded. */
final class EncryptedDatabaseBackup
{
    private const MAX_BYTES = 64 * 1024 * 1024;

    public function initializeKey(string $file): void
    {
        $parent = $this->externalDirectory(dirname($file));
        $path = $parent.DIRECTORY_SEPARATOR.basename($file);
        $this->writeExclusive($path, random_bytes(32));
    }

    public function create(PDO $source, string $keyFile, string $directory): string
    {
        [$cipher, $directory] = $this->settings($keyFile, $directory);
        if ($source->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'sqlite' || $source->inTransaction()) {
            throw new RuntimeException('Unsupported connection or active transaction.');
        }
        $size = (int) $source->query('PRAGMA page_count')->fetchColumn() * (int) $source->query('PRAGMA page_size')->fetchColumn();
        $this->budget($size);

        return $this->temporary($directory, function (string $snapshot) use ($source, $cipher, $directory): string {
            $source->exec('PRAGMA busy_timeout = 5000');
            $source->exec('VACUUM INTO '.$source->quote($snapshot));
            chmod($snapshot, 0600);
            $this->integrity($snapshot);
            $size = filesize($snapshot);
            $this->budget($size);
            $encrypted = $cipher->encryptString(file_get_contents($snapshot));
            $final = $directory.DIRECTORY_SEPARATOR.'vira-db-v1-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(16)).'.encrypted';
            $partial = $final.'.part';
            try {
                $this->writeExclusive($partial, $encrypted);
                if (file_exists($final) || ! rename($partial, $final)) {
                    throw new RuntimeException('Cannot publish backup.');
                }
            } finally {
                if (is_file($partial)) {
                    unlink($partial);
                }
            }

            return $final;
        });
    }

    public function verify(string $archive, string $keyFile, string $directory): void
    {
        [$cipher, $directory] = $this->settings($keyFile, $directory);
        $path = realpath($archive);
        if (! $path || is_link($archive) || ! is_file($path) || $this->inside($path, base_path()) || filesize($path) > self::MAX_BYTES * 3) {
            throw new RuntimeException('Invalid archive.');
        }
        $this->budget(filesize($path), self::MAX_BYTES * 3);
        $plain = $cipher->decryptString(file_get_contents($path));
        if (strlen($plain) > self::MAX_BYTES || ! str_starts_with($plain, "SQLite format 3\0")) {
            throw new RuntimeException('Invalid database payload.');
        }
        $this->temporary($directory, function (string $snapshot) use ($plain): void {
            $this->writeExclusive($snapshot, $plain);
            $this->integrity($snapshot);
        });
    }

    private function settings(string $keyFile, string $directory): array
    {
        $directory = $this->externalDirectory($directory);
        $keyPath = realpath($keyFile);
        if (! $keyPath || is_link($keyFile) || ! is_file($keyPath) || $this->inside($keyPath, base_path()) || $this->inside($keyPath, $directory) || filesize($keyPath) !== 32) {
            throw new RuntimeException('Invalid or co-located key.');
        }

        return [new Encrypter(file_get_contents($keyPath), 'AES-256-CBC'), $directory];
    }

    private function externalDirectory(string $directory): string
    {
        $path = $directory !== '' ? realpath($directory) : false;
        if (! $path || ! is_dir($path) || ! is_writable($path) || $this->inside($path, base_path())) {
            throw new RuntimeException('Private external directory required.');
        }

        return $path;
    }

    private function inside(string $path, string $directory): bool
    {
        $path = str_replace('\\', '/', $path);
        $directory = rtrim(str_replace('\\', '/', realpath($directory) ?: $directory), '/');
        if (PHP_OS_FAMILY === 'Windows') {
            $path = strtolower($path);
            $directory = strtolower($directory);
        }

        return $path === $directory || str_starts_with($path, $directory.'/');
    }

    private function budget(int $bytes, int $maximum = self::MAX_BYTES): void
    {
        $limit = ini_get('memory_limit');
        $available = $limit === '-1' ? PHP_INT_MAX : ini_parse_quantity($limit) - memory_get_usage(true);
        if ($bytes < 1 || $bytes > $maximum || $bytes * 12 + 32 * 1024 * 1024 > $available) {
            throw new RuntimeException('Snapshot exceeds safe memory budget.');
        }
    }

    private function integrity(string $snapshot): void
    {
        $db = new PDO('sqlite:'.$snapshot, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('PRAGMA query_only = ON');
        if ($db->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
            throw new RuntimeException('Database integrity failed.');
        }
    }

    private function temporary(string $directory, callable $work): mixed
    {
        $temp = $directory.DIRECTORY_SEPARATOR.'.vira-drill-'.bin2hex(random_bytes(16));
        if (! mkdir($temp, 0700)) {
            throw new RuntimeException('Cannot create private workspace.');
        }
        $snapshot = $temp.DIRECTORY_SEPARATOR.'snapshot.sqlite';
        try {
            return $work($snapshot);
        } finally {
            if (is_file($snapshot)) {
                unlink($snapshot);
            }
            rmdir($temp);
        }
    }

    private function writeExclusive(string $path, string $contents): void
    {
        $handle = fopen($path, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Cannot create private file.');
        }
        $complete = false;
        try {
            chmod($path, 0600);
            $written = 0;
            while ($written < strlen($contents)) {
                $count = fwrite($handle, substr($contents, $written));
                if ($count === false || $count === 0) {
                    throw new RuntimeException('Incomplete write.');
                }
                $written += $count;
            }
            if (! fflush($handle) || ! fsync($handle)) {
                throw new RuntimeException('Cannot synchronize backup.');
            }
            $complete = true;
        } finally {
            fclose($handle);
            if (! $complete) {
                unlink($path);
            }
        }
    }
}
