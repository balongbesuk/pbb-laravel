<?php
namespace App\Console\Commands;
use App\Models\AuditLog;
use App\Services\BackupService;
use Illuminate\Console\Command;
class BackupRun extends Command {
 protected $signature='backup:run {--dir= : Folder tujuan (default config backup.directory)}
  {--retensi-hari= : Timpa retensi hari dari konfigurasi}';
 protected $description='Buat ZIP backup konsisten (database + file privat) lalu terapkan retensi';
 public function handle(BackupService $svc): int {
  try {
   $r=$svc->create($this->option('dir')?:null);
   $pruned=$svc->prune($this->option('dir')?:null,
    $this->option('retensi-hari')!==null?(int)$this->option('retensi-hari'):null);
  } catch (\Throwable $e) {
   $this->error('Backup gagal: '.$e->getMessage());
   return self::FAILURE;
  }
  AuditLog::record('BACKUP_RUN','Backup',$r['name'],
   $r['size'].' byte, '.$r['files'].' file privat, '.$pruned.' backup lama dihapus');
  $this->info("Backup dibuat: {$r['path']} ({$r['size']} byte, {$r['files']} file privat).");
  $this->info("Retensi: $pruned backup lama dihapus.");
  return self::SUCCESS;
 }
}
