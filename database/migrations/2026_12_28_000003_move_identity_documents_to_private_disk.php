<?php

use App\Services\IdentityDocumentService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $paths = [];

        foreach (['guests', 'users'] as $table) {
            if (! Schema::hasColumn($table, 'attachments')) {
                continue;
            }
            foreach (DB::table($table)->whereNotNull('attachments')->pluck('attachments') as $json) {
                array_push($paths, ...IdentityDocumentService::paths($json));
            }
        }

        // يشمل الملفات التي لم يعد يشير إليها أي سجل
        foreach (Storage::disk('public')->files(IdentityDocumentService::DIRECTORY) as $file) {
            if (! str_starts_with(basename($file), '.')) {
                $paths[] = $file;
            }
        }

        foreach (array_unique($paths) as $path) {
            IdentityDocumentService::makePrivate($path);
        }
    }

    public function down(): void
    {
        // لا تُعاد الوثائق إلى المجلد العام.
    }
};
