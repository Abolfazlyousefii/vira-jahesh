<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class LegacyAdminPublishTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/vira-admin-publish-'.bin2hex(random_bytes(8));
        mkdir($this->directory, 0700, true);
        $files = [
            'public/back/assets/css/style.css' => 'body{color:#333}',
            'public/back/execute.php' => '<?php exit;',
            'resources/views/back/layouts/master.blade.php' => '<html lang="en"><head>@include(\'back.partials.meta\')<!-- Scripts --><script>window.Laravel = PRIVATE_USER;</script></head><body>LEGACY_ROUTES</body></html>',
        ];
        $manifest = [];
        foreach ($files as $path => $body) {
            if (! is_dir(dirname($this->directory.'/stage/'.$path))) {
                mkdir(dirname($this->directory.'/stage/'.$path), 0700, true);
            }
            file_put_contents($this->directory.'/stage/'.$path, $body);
            $manifest[] = ['path' => $path, 'size' => strlen($body), 'sha256' => hash('sha256', $body)];
        }
        file_put_contents($this->directory.'/stage/manifest.json', json_encode(['files' => $manifest]));
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_publication_uses_static_assets_and_private_original_head_without_legacy_scripts(): void
    {
        $process = $this->publish('--apply');
        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertFileExists($this->directory.'/public/back/assets/css/style.css');
        $this->assertFileDoesNotExist($this->directory.'/public/back/execute.php');
        $shell = file_get_contents($this->directory.'/compat/shell.blade.php');
        $this->assertStringContainsString('lang="fa" dir="rtl"', $shell);
        $this->assertStringNotContainsString('PRIVATE_USER', $shell);
        $this->assertStringNotContainsString('LEGACY_ROUTES', $shell);
        file_put_contents($this->directory.'/public/keep.txt', 'keep');
        $this->assertFalse($this->publish('--apply')->isSuccessful());
        $this->assertSame('keep', file_get_contents($this->directory.'/public/keep.txt'));
    }

    public function test_dry_run_and_tampered_files_do_not_write_outputs(): void
    {
        $this->assertTrue($this->publish()->isSuccessful());
        $this->assertDirectoryDoesNotExist($this->directory.'/public');
        file_put_contents($this->directory.'/stage/public/back/assets/css/style.css', 'tampered');
        $this->assertFalse($this->publish('--apply')->isSuccessful());
        $this->assertDirectoryDoesNotExist($this->directory.'/public');
    }

    private function publish(string ...$options): Process
    {
        $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/scripts/publish-laravel-shop-admin.php', '--stage='.$this->directory.'/stage', '--output='.$this->directory.'/public', '--compat='.$this->directory.'/compat', ...$options]);
        $process->run();

        return $process;
    }
}
