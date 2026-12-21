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
  [$files,$hashes]=$this->addPrivateFiles($zip,$dir);
  $manifest=['app'=>'PBB Manager Laravel','created_at'=>now()->toIso8601String(),
   'database_sha256'=>hash_file('sha256',$snap),'private_files'=>$files,'files'=>$hashes];
  $zip->addFromString('MANIFEST.json',json_encode($manifest,JSON_PRETTY_PRINT));
  $zip->addFromString('env.template',
   "APP_NAME=\"PBB Manager\"\nAPP_ENV=production\nAPP_DEBUG=false\nDB_CONNECTION=sqlite\nADMIN_PASSWORD=\nTURNSTILE_SITE_KEY=\nTURNSTILE_SECRET_KEY=\nVAPID_PUBLIC_KEY=\nVAPID_PRIVATE_KEY=\n");
  $zip->close();
  @unlink($snap);
  return ['path'=>$path,'name'=>$name,'size'=>filesize($path),'files'=>$files];
 }
 /** File privat (arsip E-SPPT, avatar/tanda tangan, peta) ikut agar backup utuh;
  *  folder backup sendiri dan sisa impor lama dikecualikan. */
 private function addPrivateFiles(ZipArchive $zip, string $backupDir): array {
  $root=rtrim(Storage::disk('local')->path(''),'/');
  if (!is_dir($root)) return [0,[]];
  $n=0; $hashes=[];
  $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS));
  foreach ($it as $file) {
   if (!$file->isFile()) continue;
   $full=$file->getPathname();
   if (str_starts_with($full,rtrim($backupDir,'/').'/')) continue;
   $rel=str_replace('\\','/',substr($full,strlen($root)+1));
   if (preg_match('#^(backups|pbb-next-lama[^/]*)/#',$rel)) continue;
   if ($zip->addFile($full,'storage/'.$rel)) { $n++; $hashes['storage/'.$rel]=hash_file('sha256',$full); }
  }
  return [$n,$hashes];
 }

 /** Restore ZIP backup Laravel utuh: database + file privat storage/*.
  *  Semua divalidasi dulu (manifest checksum bila ada, integritas SQLite,
  *  path traversal/symlink ditolak) sebelum apa pun diganti; backup
  *  keselamatan utuh dibuat sebelum swap. File privat yang sudah ada tapi
  *  tidak ada di ZIP dipertahankan (merge, bukan purge).
  *  @return array{files:int,safety:string} */
 public function restore(string $zipPath): array {
  $zip=new ZipArchive();
  if ($zip->open($zipPath)!==true) throw new \RuntimeException('ZIP tidak valid.');
  try {
   $dbContent=$zip->getFromName('database.sqlite');
   if ($dbContent===false || !str_starts_with($dbContent,'SQLite format 3'))
    throw new \RuntimeException('database.sqlite tidak ditemukan/tidak valid.');
   $manifest=json_decode((string)$zip->getFromName('MANIFEST.json'),true);
   if (is_array($manifest) && !empty($manifest['database_sha256'])
       && !hash_equals((string)$manifest['database_sha256'],hash('sha256',$dbContent)))
    throw new \RuntimeException('Checksum database backup tidak cocok (file rusak/diubah).');
   // Kumpulkan + validasi entri file privat sebelum menyentuh disk.
   $entries=[]; $total=0;
   for ($i=0;$i<$zip->numFiles;$i++) {
    $name=str_replace('\\','/',$zip->getNameIndex($i));
    if (!str_starts_with($name,'storage/') || str_ends_with($name,'/')) continue;
    $rel=substr($name,8);
    if ($rel==='' || str_contains($rel,'..') || str_starts_with($rel,'/')
        || preg_match('#^(backups|pbb-next-lama[^/]*)/#',$rel))
     throw new \RuntimeException('Entri ZIP mencurigakan ditolak: '.$name);
    $opsys=0; $attr=0; $zip->getExternalAttributesIndex($i,$opsys,$attr);
    if ((($attr>>16)&0xF000)===0xA000) throw new \RuntimeException('Symlink di ZIP ditolak: '.$name);
    $stat=$zip->statIndex($i); $total+=$stat['size']??0;
    if (count($entries)>=20000 || $total>2*1024*1024*1024)
     throw new \RuntimeException('ZIP backup terlalu besar.');
    $entries[$name]=$rel;
   }
   if (is_array($manifest) && !empty($manifest['files']) && is_array($manifest['files'])) {
    foreach ($manifest['files'] as $name=>$hash) {
     $content=$zip->getFromName($name);
     if ($content===false || !hash_equals((string)$hash,hash('sha256',$content)))
      throw new \RuntimeException('Checksum file backup tidak cocok: '.$name);
    }
   }
   $tmp=tempnam(sys_get_temp_dir(),'pbb-restore-'); file_put_contents($tmp,$dbContent);
   try {
    $pdo=new \PDO('sqlite:'.$tmp); $ok=$pdo->query('PRAGMA integrity_check')->fetchColumn(); $pdo=null;
   } finally { }
   if ($ok!=='ok') { @unlink($tmp); throw new \RuntimeException('Integritas database backup gagal.'); }
   // Backup keselamatan utuh dulu, baru swap database + file privat.
   $safety=$this->create();
   $db=config('database.connections.sqlite.database');
   DB::disconnect();
   if ($db && $db!==':memory:') { copy($tmp,$db); @unlink($db.'-wal'); @unlink($db.'-shm'); }
   @unlink($tmp);
   $root=rtrim(Storage::disk('local')->path(''),'/');
   foreach ($entries as $name=>$rel) {
    $dest=$root.'/'.$rel;
    if (!is_dir(dirname($dest))) mkdir(dirname($dest),0775,true);
    $in=$zip->getStream($name); if (!$in) continue;
    $out=fopen($dest,'wb'); stream_copy_to_stream($in,$out); fclose($out); fclose($in);
   }
   return ['files'=>count($entries),'safety'=>$safety['name']];
  } finally { $zip->close(); }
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
