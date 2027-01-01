<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class BackupRunCommand extends Command
{
    protected $signature = 'backup:run';

    protected $description = 'نسخة احتياطية من قاعدة البيانات والملفات المرفوعة';

    public function handle(BackupService $backup): int
    {
        try {
            $file = $backup->create();
        } catch (\Throwable $e) {
            Log::error('Backup failed: ' . $e->getMessage());
            $this->error('فشل النسخ الاحتياطي: ' . $e->getMessage());

            return self::FAILURE;
        }

        $removed = $backup->prune((int) config('backup.keep'));
        $this->info("تم حفظ النسخة: {$file} (" . round(filesize($file) / 1048576, 2) . ' MB)');
        if ($removed) {
            $this->line("حُذفت {$removed} نسخة قديمة.");
        }

        return self::SUCCESS;
    }
}
