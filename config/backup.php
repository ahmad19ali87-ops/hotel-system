<?php

return [

    /*
    | مجلد النسخ الاحتياطية. إن تُرك فارغاً يُستخدم ~/hotel-backups على الاستضافة
    | (خارج مجلد الموقع حتى لا يمكن تنزيلها من المتصفح).
    */
    'path' => env('BACKUP_PATH'),

    /* عدد النسخ المحتفظ بها. */
    'keep' => (int) env('BACKUP_KEEP', 14),

    /* المجلدات التي تُنسخ مع قاعدة البيانات: الاسم داخل النسخة => المسار. */
    'folders' => [
        'private' => storage_path('app/private'),
        'public-storage' => public_path('storage'),
    ],

];
