<?php

namespace Tests\Feature;

use App\Support\EncryptedDatabaseBackup;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use PDO;
use Tests\TestCase;

class EncryptedBackupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/vira-backup-test-'.bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        mkdir($this->root.'/archives', 0700);
        file_put_contents($this->root.'/key', random_bytes(32));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root.'/archives/*') as $file) {
            unlink($file);
        }
        rmdir($this->root.'/archives');
        unlink($this->root.'/key');
        rmdir($this->root);
        parent::tearDown();
    }

    public function test_consistent_snapshot_round_trip_and_drill_leave_no_plaintext(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT)');
        $db->exec("INSERT INTO customers VALUES (1, 'private-customer-marker')");
        $backup = app(EncryptedDatabaseBackup::class);
        $file = $backup->create($db, $this->root.'/key', $this->root.'/archives');
        $this->assertStringNotContainsString('private-customer-marker', file_get_contents($file));
        $this->assertStringNotContainsString('SQLite format', file_get_contents($file));
        $backup->verify($file, $this->root.'/key', $this->root.'/archives');
        $this->assertCount(1, glob($this->root.'/archives/*'));
        $plain = (new Encrypter(file_get_contents($this->root.'/key'), 'AES-256-CBC'))->decryptString(file_get_contents($file));
        $this->assertStringStartsWith("SQLite format 3\0", $plain);
        $this->assertStringContainsString('private-customer-marker', $plain);
        $this->assertSame(1, (int) $db->query('SELECT COUNT(*) FROM customers')->fetchColumn());
    }

    public function test_tampering_and_wrong_keys_fail_without_leftover_plaintext(): void
    {
        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE example (id INTEGER)');
        $backup = app(EncryptedDatabaseBackup::class);
        $file = $backup->create($db, $this->root.'/key', $this->root.'/archives');
        $originalKey = file_get_contents($this->root.'/key');
        file_put_contents($this->root.'/key', random_bytes(32));
        try {
            $backup->verify($file, $this->root.'/key', $this->root.'/archives');
            $this->fail('Wrong key must fail');
        } catch (DecryptException) {
            $this->assertCount(1, glob($this->root.'/archives/*'));
        }
        file_put_contents($this->root.'/key', $originalKey);
        file_put_contents($file, substr(file_get_contents($file), 0, -20));
        $this->expectException(DecryptException::class);
        $backup->verify($file, $this->root.'/key', $this->root.'/archives');
    }

    public function test_backup_directory_and_key_must_be_separate_and_outside_project(): void
    {
        $backup = app(EncryptedDatabaseBackup::class);
        $this->expectException(\RuntimeException::class);
        $backup->create(new PDO('sqlite::memory:'), $this->root.'/key', base_path('storage'));
    }

    public function test_key_inside_archive_directory_is_rejected(): void
    {
        file_put_contents($this->root.'/archives/key', random_bytes(32));
        $this->expectException(\RuntimeException::class);
        app(EncryptedDatabaseBackup::class)->create(new PDO('sqlite::memory:'), $this->root.'/archives/key', $this->root.'/archives');
    }

    public function test_existing_key_is_never_overwritten(): void
    {
        $original = file_get_contents($this->root.'/key');
        try {
            app(EncryptedDatabaseBackup::class)->initializeKey($this->root.'/key');
            $this->fail('Existing key must remain intact');
        } catch (\RuntimeException|\ErrorException) {
            $this->assertSame($original, file_get_contents($this->root.'/key'));
        }
    }

    public function test_authenticated_non_database_payload_fails_without_temp_files(): void
    {
        $file = $this->root.'/archives/invalid.encrypted';
        $cipher = new Encrypter(file_get_contents($this->root.'/key'), 'AES-256-CBC');
        file_put_contents($file, $cipher->encryptString('not a database'));
        try {
            app(EncryptedDatabaseBackup::class)->verify($file, $this->root.'/key', $this->root.'/archives');
            $this->fail('Non-database payload must fail');
        } catch (\RuntimeException) {
            $this->assertCount(0, glob($this->root.'/archives/.vira-*'));
        }
    }

    public function test_cli_create_verifies_a_synthetic_database_and_does_not_expose_its_contents(): void
    {
        config(['backup.key_file' => $this->root.'/key', 'backup.directory' => $this->root.'/archives']);
        DB::statement('CREATE TABLE backup_probe (id INTEGER PRIMARY KEY, secret TEXT)');
        DB::insert('INSERT INTO backup_probe VALUES (?, ?)', [1, 'never-print-marker']);
        $this->artisan('vira:backup', ['operation' => 'create'])->assertSuccessful();
        $this->assertSame(1, DB::table('backup_probe')->count());
        $this->assertCount(1, glob($this->root.'/archives/*.encrypted'));
    }

    public function test_no_web_management_route_is_added_and_missing_configuration_fails_safely(): void
    {
        config(['backup.key_file' => '', 'backup.directory' => '']);
        $this->artisan('vira:backup', ['operation' => 'create'])->assertFailed();
        $this->get('/internal/backup')->assertNotFound();
    }

    public function test_wal_snapshot_contains_committed_rows_and_excludes_uncommitted_rows(): void
    {
        $source = $this->root.'/source.sqlite';
        try {
            $writer = new PDO('sqlite:'.$source);
            $writer->exec('PRAGMA journal_mode = WAL');
            $writer->exec('CREATE TABLE records (id INTEGER PRIMARY KEY, label TEXT)');
            $writer->exec("INSERT INTO records VALUES (1, 'committed-marker')");
            $writer->beginTransaction();
            $writer->exec("INSERT INTO records VALUES (2, 'uncommitted-marker')");
            $reader = new PDO('sqlite:'.$source);
            $file = app(EncryptedDatabaseBackup::class)->create($reader, $this->root.'/key', $this->root.'/archives');
            $plain = (new Encrypter(file_get_contents($this->root.'/key'), 'AES-256-CBC'))->decryptString(file_get_contents($file));
            $this->assertStringContainsString('committed-marker', $plain);
            $this->assertStringNotContainsString('uncommitted-marker', $plain);
            $writer->rollBack();
        } finally {
            $reader = $writer = null;
            foreach ([$source, $source.'-wal', $source.'-shm'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    public function test_mysql_backup_is_explicitly_rejected_before_connecting(): void
    {
        config(['database.default' => 'mysql']);
        $this->artisan('vira:backup', ['operation' => 'create'])
            ->expectsOutputToContain('فقط SQLite')
            ->assertFailed();
    }
}
