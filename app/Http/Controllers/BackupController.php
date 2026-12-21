<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Inertia\Inertia;
use ZipArchive;
class BackupController extends Controller {
 public function index() {
  $dir=storage_path('app/backups'); $files=is_dir($dir)?collect(glob($dir.'/*.zip'))->map(fn($f)=>['name'=>basename($f),'size'=>filesize($f),'time'=>date('Y-m-d H:i:s',filemtime($f))])->sortByDesc('time')->values():[];
  return Inertia::render('Backup',['files'=>$files]);
 }
 public function download() {
  $db=config('database.connections.sqlite.database');
  $dir=storage_path('app/backups'); @mkdir($dir,0775,true);
  $name='backup-pbb-'.now()->format('Ymd-His').'.zip'; $path=$dir.'/'.$name;
  // snapshot konsisten lewat VACUUM INTO
  $snap=$dir.'/snapshot-'.uniqid().'.sqlite';
  try { \DB::statement('VACUUM INTO ?',[$snap]); } catch (\Throwable $e) { if (!is_file($db)) throw $e; copy($db,$snap); }
  $zip=new ZipArchive(); $zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE);
  $zip->addFile($snap,'database.sqlite');
  $manifest=['app'=>'PBB Manager Laravel','created_at'=>now()->toIso8601String(),'database_sha256'=>hash_file('sha256',$snap)];
  $zip->addFromString('MANIFEST.json',json_encode($manifest,JSON_PRETTY_PRINT));
  $zip->addFromString('env.template',"APP_NAME=\"PBB Manager\"\nAPP_ENV=production\nDB_CONNECTION=sqlite\nADMIN_PASSWORD=\nTURNSTILE_SITE_KEY=\nTURNSTILE_SECRET_KEY=\n");
  $zip->close(); @unlink($snap);
  return response()->download($path,$name);
 }
 public function restore(Request $request) {
  $request->validate(['file'=>'required|file|max:512000']);
  if (\App\Services\NextBackupImporter::isNextBackup($request->file('file')->getRealPath())) {
   try { $r=app(\App\Services\NextBackupImporter::class)->import($request->file('file')->getRealPath()); }
   catch (\RuntimeException $e) { abort(422,$e->getMessage()); }
   \Auth::logout(); $request->session()->invalidate();
   return redirect('/login')->with('success',"Backup Next.js terimpor: {$r['tax']} data pajak, {$r['users']} pengguna, {$r['ledger']} catatan pembayaran, {$r['files']} file. Login ulang dengan akun dari backup.");
  }
  $zip=new ZipArchive(); abort_unless($zip->open($request->file('file')->getRealPath())===true,422,'ZIP tidak valid.');
  $content=$zip->getFromName('database.sqlite'); $zip->close();
  abort_unless($content!==false && str_starts_with($content,'SQLite format 3'),422,'database.sqlite tidak ditemukan/tidak valid.');
  $tmp=tempnam(sys_get_temp_dir(),'pbb-restore-'); file_put_contents($tmp,$content);
  $pdo=new \PDO('sqlite:'.$tmp); $ok=$pdo->query('PRAGMA integrity_check')->fetchColumn(); $pdo=null;
  abort_unless($ok==='ok',422,'Integritas database backup gagal.');
  $db=config('database.connections.sqlite.database'); $dir=storage_path('app/backups'); @mkdir($dir,0775,true);
  if(is_file($db)) copy($db,$dir.'/sebelum-restore-'.now()->format('Ymd-His').'.sqlite');
  \DB::disconnect(); copy($tmp,$db); @unlink($tmp);
  return back()->with('success','Restore selesai. Backup keselamatan dibuat sebelum restore.');
 }
}
