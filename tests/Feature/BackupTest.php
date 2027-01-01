<?php

namespace Tests\Feature;

use App\Services\BackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BackupTest extends TestCase
{

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->root = sys_get_temp_dir() . '/backup-test-' . uniqid();
        File::makeDirectory($this->root . '/docs/id', 0755, true);
        config(['backup.path' => $this->root . '/out', 'backup.folders' => ['private' => $this->root . '/docs']]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function addHotel(string $name, string $slug): void
    {
        DB::table('hotels')->insert(['name' => $name, 'slug' => $slug, 'province' => 'دمشق']);
    }

    public function test_backup_brings_back_data_and_files(): void
    {
        $name = "فندق 'الشام';\n-- \\ سطر ثان";
        $this->addHotel($name, 'one');
        File::put($this->root . '/docs/id/a.jpg', "binary\0data");

        $this->artisan('backup:run')->assertSuccessful();
        $file = app(BackupService::class)->list()[0];

        DB::table('hotels')->delete();
        $this->addHotel('بعد النسخة', 'two');
        File::delete($this->root . '/docs/id/a.jpg');

        $this->artisan('backup:restore', ['file' => basename($file), '--force' => true])->assertSuccessful();

        $this->assertSame([$name], DB::table('hotels')->pluck('name')->all());
        $this->assertSame("binary\0data", File::get($this->root . '/docs/id/a.jpg'));
        // نسخة الأمان تُؤخذ قبل الاسترجاع
        $this->assertCount(2, app(BackupService::class)->list());
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        config(['backup.keep' => 2]);

        foreach (range(1, 4) as $day) {
            $this->travelTo(now()->startOfDay()->addDays($day));
            $this->artisan('backup:run')->assertSuccessful();
        }

        $files = app(BackupService::class)->list();
        $this->assertCount(2, $files);
        $this->assertStringContainsString(now()->format('Y-m-d'), $files[0]);
    }
}
