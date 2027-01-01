<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use Illuminate\Console\Command;

class BackupRestoreCommand extends Command
{
    protected $signature = 'backup:restore {file? : اسم النسخة أو مسارها} {--force : دون سؤال تأكيد}';

    protected $description = 'استرجاع نسخة احتياطية (تستبدل البيانات الحالية)';

    public function handle(BackupService $backup): int
    {
        $file = $this->argument('file');

        if (! $file) {
            $this->line('النسخ المتوفرة في ' . $backup->directory() . ':');
            foreach ($backup->list() as $path) {
                $this->line('  ' . basename($path) . '  (' . round(filesize($path) / 1048576, 2) . ' MB)');
            }
            $this->line('للاسترجاع: php artisan backup:restore اسم-الملف');

            return self::SUCCESS;
        }

        if (! is_file($file)) {
            $file = $backup->directory() . '/' . basename($file);
        }
        if (! is_file($file)) {
            $this->error('النسخة غير موجودة.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm('ستُستبدل كل البيانات الحالية بما في النسخة. متابعة؟')) {
            return self::FAILURE;
        }

        // نسخة أمان من الوضع الحالي قبل أي تغيير
        $this->info('نسخة أمان قبل الاسترجاع: ' . $backup->create());

        $this->call('down');
        try {
            $backup->restore($file);
        } finally {
            $this->call('up');
        }

        $this->info('تم الاسترجاع. شغّل الآن: php artisan migrate --force');

        return self::SUCCESS;
    }
}
