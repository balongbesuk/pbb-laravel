<?php
namespace App\Services;
use Illuminate\Support\Facades\{DB,Storage};
use ZipArchive;
/** Pembuat ZIP backup konsisten: snapshot SQLite (VACUUM INTO) + manifest
 *  checksum + template env tanpa rahasia + file privat (arsip/profil/peta).
 *  Dipakai tombol unduh admin dan command terjadwal `backup:run`. */
class BackupService {
 public function directory(?string $dir=null): string {
  $dir=$dir ?: (string)config('backup.directory','backups');
  if (!str_starts_with($dir,'/')) $dir=storage_path('app/'.$dir);
  if (!is_dir($dir)) mkdir($dir,0775,true);
  return $dir;
 }
 /** @return array{path:string,name:string,size:int,files:int} */
 public function create(?string $dir=null): array {
  $dir=$this->directory($dir);
  $name='backup-pbb-'.now()->format('Ymd-His').'.zip';
  $path=$dir.'/'.$name;
  // Nama sama dalam detik yang sama: beri akhiran acak agar tidak menimpa.
  if (is_file($path)) { $name='backup-pbb-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(3)).'.zip'; $path=$dir.'/'.$name; }
  $db=config('database.connections.sqlite.database');
  $snap=$dir.'/snapshot-'.uniqid().'.sqlite';
  try { DB::statement('VACUUM INTO ?',[$snap]); }
  catch (\Throwable $e) { if (!is_file($db)) throw $e; copy($db,$snap); }
  $zip=new ZipArchive();
  if ($zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true)
   throw new \RuntimeException('Tidak bisa membuat ZIP backup di '.$dir);
  $zip->addFile($snap,'database.sqlite');
  $files=$this->addPrivateFiles($zip,$dir);
  $manifest=['app'=>'PBB Manager Laravel','created_at'=>now()->toIso8601String(),
   'database_sha256'=>hash_file('sha256',$snap),'private_files'=>$files];
  $zip->addFromString('MANIFEST.json',json_encode($manifest,JSON_PRETTY_PRINT));
  $zip->addFromString('env.template',
   "APP_NAME=\"PBB Manager\"\nAPP_ENV=production\nAPP_DEBUG=false\nDB_CONNECTION=sqlite\nADMIN_PASSWORD=\nTURNSTILE_SITE_KEY=\nTURNSTILE_SECRET_KEY=\nVAPID_PUBLIC_KEY=\nVAPID_PRIVATE_KEY=\n");
  $zip->close();
  @unlink($snap);
  return ['path'=>$path,'name'=>$name,'size'=>filesize($path),'files'=>$files];
 }
 /** File privat (arsip E-SPPT, avatar/tanda tangan, peta) ikut agar backup utuh;
  *  folder backup sendiri dan sisa impor lama dikecualikan. */
 private function addPrivateFiles(ZipArchive $zip, string $backupDir): int {
  $root=rtrim(Storage::disk('local')->path(''),'/');
  if (!is_dir($root)) return 0;
  $n=0;
  $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
  foreach ($it as $file) {
   if (!$file->isFile()) continue;
   $full=$file->getPathname();
   if (str_starts_with($full,rtrim($backupDir,'/').'/')) continue;
   $rel=str_replace('\\','/',substr($full,strlen($root)+1));
   if (preg_match('#^(backups|pbb-next-lama[^/]*)/#',$rel)) continue;
   if ($zip->addFile($full,'storage/'.$rel)) $n++;
  }
  return $n;
 }
 /** Hapus ZIP backup lama sesuai retensi; file terbaru selalu disimpan.
  *  @return int jumlah file terhapus */
 public function prune(?string $dir=null, ?int $retentionDays=null, ?int $maxFiles=null): int {
  $dir=$this->directory($dir);
  $days=$retentionDays ?? (int)config('backup.retention_days',14);
  $max=$maxFiles ?? (int)config('backup.max_files',14);
  $files=glob($dir.'/backup-pbb-*.zip')?:[];
  usort($files,fn($a,$b)=>filemtime($b)<=>filemtime($a)); // terbaru dulu
  $deleted=0; $cutoff=time()-max(0,$days)*86400;
  foreach ($files as $i=>$f) {
   if ($i===0) continue; // jangan pernah hapus yang terbaru
   if (($days>0 && filemtime($f)<$cutoff) || ($max>0 && $i>=$max)) {
    if (@unlink($f)) $deleted++;
   }
  }
  return $deleted;
 }
}
