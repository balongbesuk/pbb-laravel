<?php
namespace App\Http\Controllers;
use App\Models\{ArchiveFile,AuditLog,TaxData,VillageConfig};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
/** Unduh E-SPPT oleh warga: pola PIN sama kwitansi (sesi pin_verified),
 *  hanya arsip CONFIRMED dengan NOP+tahun cocok. Tanpa PIN tidak bocor. */
class EspptController extends Controller {
 public static function archiveFor(TaxData $tax): ?ArchiveFile {
  // Saklar arsip mati: tidak ada E-SPPT yang ditawarkan maupun diunduh.
  if (!VillageConfig::current()->featureEnabled('enable_archive')) return null;
  $digits=preg_replace('/\D/','',$tax->nop);
  return ArchiveFile::where('tahun',$tax->tahun)->where('review_status','CONFIRMED')
   ->whereRaw("replace(replace(replace(coalesce(nop,''),'.',''),'-',''),' ','') = ?",[$digits])
   ->latest()->first();
 }
 public function download(Request $r, TaxData $tax) {
  $cfg=VillageConfig::current();
  $allowed=$r->user() || ($cfg->show_receipt_public && $r->session()->get('pin_verified.'.$tax->id));
  abort_unless($allowed,401,'Verifikasi PIN NOP diperlukan.');
  $archive=self::archiveFor($tax);
  abort_unless($archive && Storage::disk('local')->exists($archive->path),404,
   'E-SPPT untuk NOP dan tahun ini belum tersedia di arsip desa.');
  AuditLog::record('ESPPT_DOWNLOAD','ArchiveFile',$archive->nama_file,
   $tax->nop.'/'.$tax->tahun.' oleh '.($r->user()?->username??'warga (PIN)'),$r->user()?->id);
  return Storage::disk('local')->download($archive->path,$archive->nama_file,
   ['Cache-Control'=>'private, no-store']);
 }
}
