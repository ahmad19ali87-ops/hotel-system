<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;
use ZipArchive;

/**
 * نسخة واحدة = ملف zip فيه database.sql والملفات المرفوعة.
 * يعمل بـ PHP وحده (دون mysqldump) ليناسب الاستضافة المشتركة.
 */
class BackupService
{
    /** سطر يفصل بين الأوامر؛ وهو تعليق SQL فيبقى الملف صالحاً للاستيراد في phpMyAdmin. */
    private const SEPARATOR = "\n-- @@\n";

    private const NAME = '/^backup-\d{4}-\d{2}-\d{2}_\d{6}-[a-z0-9]{6}\.zip$/';

    public function directory(): string
    {
        if ($path = config('backup.path')) {
            return rtrim($path, '/\\');
        }

        $base = str_replace('\\', '/', base_path());
        foreach (['/domains/', '/public_html/'] as $marker) {
            if (($at = strpos($base, $marker)) !== false) {
                return substr($base, 0, $at) . '/hotel-backups';
            }
        }

        return storage_path('app/backups');
    }

    /** @return list<string> الأحدث أولاً */
    public function list(): array
    {
        $files = array_filter(glob($this->directory() . '/backup-*.zip') ?: [], fn ($f) => preg_match(self::NAME, basename($f)));
        rsort($files);

        return array_values($files);
    }

    public function create(): string
    {
        $directory = $this->directory();
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException("تعذر إنشاء مجلد النسخ: {$directory}");
        }

        $name = 'backup-' . now()->format('Y-m-d_His') . '-' . substr(bin2hex(random_bytes(4)), 0, 6) . '.zip';
        $partial = "{$directory}/{$name}.part";
        $sql = tempnam($directory, 'sql');

        try {
            $this->dumpDatabase($sql);

            $zip = new ZipArchive();
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('تعذر إنشاء ملف النسخة.');
            }
            $zip->addFile($sql, 'database.sql');

            foreach (config('backup.folders') as $label => $folder) {
                foreach ($this->filesIn($folder) as $relative => $absolute) {
                    $zip->addFile($absolute, "files/{$label}/{$relative}");
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('تعذر حفظ ملف النسخة (تحقق من مساحة القرص).');
            }

            rename($partial, "{$directory}/{$name}");
            @chmod("{$directory}/{$name}", 0600);
        } finally {
            @unlink($sql);
            @unlink($partial);
        }

        return "{$directory}/{$name}";
    }

    /** يحذف الأقدم ويُبقي آخر $keep نسخة (واحدة على الأقل). */
    public function prune(int $keep): int
    {
        $old = array_slice($this->list(), max(1, $keep));
        array_map('unlink', $old);

        return count($old);
    }

    public function restore(string $file): void
    {
        $zip = new ZipArchive();
        if (! is_file($file) || $zip->open($file) !== true) {
            throw new RuntimeException('ملف النسخة غير موجود أو تالف.');
        }

        $sql = $zip->getFromName('database.sql');
        if ($sql === false) {
            throw new RuntimeException('النسخة لا تحتوي على قاعدة البيانات.');
        }

        $this->restoreDatabase($sql);

        $folders = config('backup.folders');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->getNameIndex($i);
            if (! preg_match('#^files/([^/]+)/(.+)$#', $entry, $m) || ! isset($folders[$m[1]])
                || in_array('..', explode('/', $m[2]), true) || str_ends_with($entry, '/')) {
                continue;
            }

            $target = $folders[$m[1]] . '/' . $m[2];
            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0755, true);
            }
            file_put_contents($target, $zip->getFromIndex($i));
        }

        $zip->close();
    }

    private function filesIn(string $folder): iterable
    {
        if (! is_dir($folder)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->isReadable()) {
                yield str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1)) => $file->getPathname();
            }
        }
    }

    private function isMysql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** @return array<string,string> اسم الجدول => أمر إنشائه */
    private function tables(): array
    {
        $tables = [];

        if ($this->isMysql()) {
            foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
                $name = array_values((array) $row)[0];
                $tables[$name] = ((array) DB::selectOne('SHOW CREATE TABLE ' . $this->quoteName($name)))['Create Table'];
            }

            return $tables;
        }

        foreach (DB::select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $row) {
            $tables[$row->name] = $row->sql;
        }

        return $tables;
    }

    private function quoteName(string $name): string
    {
        return $this->isMysql() ? '`' . str_replace('`', '``', $name) . '`' : '"' . str_replace('"', '""', $name) . '"';
    }

    private function dumpDatabase(string $file): void
    {
        $handle = fopen($file, 'wb');
        $write = function (string $statement) use ($handle) {
            if (fwrite($handle, $statement . ';' . self::SEPARATOR) === false) {
                throw new RuntimeException('تعذرت الكتابة على القرص.');
            }
        };

        try {
            // معاملة واحدة حتى تكون كل الجداول من اللحظة نفسها
            DB::transaction(function () use ($write) {
                $pdo = DB::connection()->getPdo();

                foreach ($this->tables() as $table => $create) {
                    $write('DROP TABLE IF EXISTS ' . $this->quoteName($table));
                    $write($create);

                    $rows = $pdo->query('SELECT * FROM ' . $this->quoteName($table));
                    while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
                        $columns = implode(', ', array_map(fn ($c) => $this->quoteName($c), array_keys($row)));
                        $values = implode(', ', array_map(fn ($v) => match (true) {
                            $v === null => 'NULL',
                            is_int($v), is_float($v) => var_export($v, true),
                            default => $pdo->quote((string) $v),
                        }, $row));
                        $write('INSERT INTO ' . $this->quoteName($table) . " ({$columns}) VALUES ({$values})");
                    }
                }

                if (! $this->isMysql()) {
                    foreach (DB::select("SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL") as $index) {
                        $write($index->sql);
                    }
                }
            });
        } finally {
            fclose($handle);
        }
    }

    private function restoreDatabase(string $sql): void
    {
        $pdo = DB::connection()->getPdo();
        $off = $this->isMysql() ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA foreign_keys = OFF';
        $on = $this->isMysql() ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys = ON';

        $pdo->exec($off);
        try {
            // جداول أُضيفت بعد أخذ النسخة تُحذف حتى تعود القاعدة كما كانت
            foreach (array_keys($this->tables()) as $table) {
                $pdo->exec('DROP TABLE IF EXISTS ' . $this->quoteName($table));
            }

            foreach (explode(self::SEPARATOR, $sql) as $statement) {
                if (trim($statement) !== '') {
                    $pdo->exec($statement);
                }
            }
        } finally {
            $pdo->exec($on);
        }
    }
}
