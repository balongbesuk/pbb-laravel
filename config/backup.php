<?php
return [
 // Folder ZIP backup (relatif storage/app bila bukan path absolut).
 'directory' => env('BACKUP_DIRECTORY', 'backups'),
 // Retensi backup terjadwal: hapus ZIP lebih tua dari sekian hari dan
 // simpan maksimal sekian file (yang terbaru selalu dipertahankan).
 'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 14),
 'max_files' => (int) env('BACKUP_MAX_FILES', 14),
 // Jam jalan scheduler harian (format HH:MM, zona waktu aplikasi).
 'time' => env('BACKUP_TIME', '02:00'),
];
