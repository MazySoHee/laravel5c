<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => [
                'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'keuangan',
                'username' => 'root', 'password' => 'rahasia', 'dump_binary' => 'mysqldump',
            ],
        ]);
    }

    public function test_dumps_mysql_without_password_in_arguments_and_keeps_seven_newest(): void
    {
        Process::fake();
        $dir = Storage::disk('local')->path('backups');
        File::ensureDirectoryExists($dir);
        foreach (range(1, 8) as $day) {
            File::put($dir.'/sakuria-2026-12-0'.$day.'-020000.sql', 'lama');
        }
        File::put($dir.'/catatan.txt', 'bukan backup');

        $this->travelTo('2026-12-20 02:00:00');
        $this->artisan('sakuria:backup')->assertSuccessful();

        Process::assertRan(function (PendingProcess $process) {
            $args = implode(' ', $process->command);

            return str_contains($args, '--result-file=') && str_ends_with($args, 'keuangan')
                && ! str_contains($args, 'rahasia') && $process->environment['MYSQL_PWD'] === 'rahasia';
        });

        $left = collect(File::files($dir))->map->getFilename()->sort()->values()->all();
        // 7 terbaru dari 8 file lama (backup hari ini tidak dibuat sungguhan oleh Process palsu), file lain tidak disentuh
        $this->assertSame(['catatan.txt', 'sakuria-2026-12-02-020000.sql', 'sakuria-2026-12-03-020000.sql', 'sakuria-2026-12-04-020000.sql',
            'sakuria-2026-12-05-020000.sql', 'sakuria-2026-12-06-020000.sql', 'sakuria-2026-12-07-020000.sql', 'sakuria-2026-12-08-020000.sql'], $left);
    }

    public function test_failed_dump_reports_error_and_leaves_no_partial_file(): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'Access denied', exitCode: 2));
        $this->travelTo('2026-12-20 02:00:00');

        $this->artisan('sakuria:backup')->expectsOutputToContain('Backup gagal: Access denied')->assertFailed();
        $this->assertFileDoesNotExist(Storage::disk('local')->path('backups/sakuria-2026-12-20-020000.sql'));
    }

    public function test_is_scheduled_daily(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('sakuria:backup');
    }
}
