<?php
namespace App\Http\Controllers;
use App\Services\BackupService;
use Illuminate\Http\Request;
use Inertia\Inertia;
class BackupController extends Controller {
 public function index() {
  $dir=storage_path('app/backups'); $files=is_dir($dir)?collect(glob($dir.'/*.zip'))->map(fn($f)=>['name'=>basename($f),'size'=>filesize($f),'time'=>date('Y-m-d H:i:s',filemtime($f))])->sortByDesc('time')->values():[];
  return Inertia::render('Backup',['files'=>$files]);
 }
 public function download(BackupService $svc) {
  $r=$svc->create();
  return response()->download($r['path'],$r['name']);
 }
 public function restore(Request $request) {
  $request->validate(['file'=>'required|file|max:512000']);
  if (\App\Services\NextBackupImporter::isNextBackup($request->file('file')->getRealPath())) {
   try { $r=app(\App\Services\NextBackupImporter::class)->import($request->file('file')->getRealPath()); }
   catch (\RuntimeException $e) { abort(422,$e->getMessage()); }
   \Auth::logout(); $request->session()->invalidate();
   return redirect('/login')->with('success',"Backup Next.js terimpor: {$r['tax']} data pajak, {$r['users']} pengguna, {$r['ledger']} catatan pembayaran, {$r['files']} file. Login ulang dengan akun dari backup.");
  }
  try { $r=app(BackupService::class)->restore($request->file('file')->getRealPath()); }
  catch (\RuntimeException $e) { abort(422,$e->getMessage()); }
  \App\Models\AuditLog::record('BACKUP_RESTORE','Backup',$r['safety'],
   "Restore ZIP utuh: database + {$r['files']} file privat. Backup keselamatan: {$r['safety']}",$request->user()?->id);
  \Auth::logout(); $request->session()->invalidate();
  return redirect('/login')->with('success',
   "Restore selesai: database + {$r['files']} file privat dipulihkan. Backup keselamatan {$r['safety']} dibuat sebelum restore. Login ulang dengan akun dari backup.");
 }
}
