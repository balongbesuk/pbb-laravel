<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup terjadwal harian (jam dari BACKUP_TIME, retensi BACKUP_RETENTION_DAYS).
// Server cukup menjalankan `php artisan schedule:run` tiap menit via cron;
// lihat docs/INSTAL-UPDATE-AAPANEL.md.
Schedule::command('backup:run')
    ->dailyAt(config('backup.time', '02:00'))
    ->withoutOverlapping();
