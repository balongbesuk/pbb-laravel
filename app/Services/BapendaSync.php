<?php
namespace App\Services;
use App\Models\AuditLog;
use App\Models\TaxData;
use App\Models\VillageConfig;
use Illuminate\Support\Facades\Http;

class BapendaSync {
 public function __construct(private PaymentService $payments) {}

 public static function dottedNop(string $clean): string {
  return substr($clean,0,2).'.'.substr($clean,2,2).'.'.substr($clean,4,3).'.'.substr($clean,7,3).'.'.substr($clean,10,3).'-'.substr($clean,13,4).'.'.substr($clean,17,1);
 }
 public static function jombangUrl(string $clean): string {
  $p=[substr($clean,0,2),substr($clean,2,2),substr($clean,4,3),substr($clean,7,3),substr($clean,10,3),substr($clean,13,4),substr($clean,17,1)];
  return 'https://bapenda.jombangkab.go.id/cek-bayar/ceknopbayar-jmb.kab?module=pbb&kata='.$p[0].'&kata1='.$p[1].'&kata2='.$p[2].'&kata3='.$p[3].'&kata4='.$p[4].'&kata5='.$p[5].'&kata6='.$p[6].'&viewpbb=';
 }
 /** Parse halaman cek-bayar Bapenda: baris tahun cocok, tagihan<=0 atau tgl bayar ada => lunas. */
 public static function parseHtml(string $html, int $tahun): array {
  $isLunas=false; $date=null;
  if (preg_match_all('/<tr[^>]*>(.*?)<\/tr>/is',$html,$rows)) {
   foreach ($rows[1] as $row) {
    if (!preg_match_all('/<td[^>]*>(.*?)<\/td>/is',$row,$tds)) continue;
    $cells=array_map(fn($c)=>trim(html_entity_decode(strip_tags($c))),$tds[1]);
    if (count($cells)>=10 && $cells[0]===(string)$tahun) {
     $tagihan=(float)str_replace(',','.',str_replace('.','',$cells[4]));
     $tgl=$cells[9];
     if ($tagihan<=0 || (strlen($tgl)>=8 && $tgl!=='-')) { $isLunas=true; if($tgl && $tgl!=='-') $date=self::parseDate($tgl); }
    }
   }
  }
  return ['is_paid'=>$isLunas,'date'=>$date];
 }
 public static function parseDate(string $s): ?string {
  $parts=explode('-',trim($s)); if(count($parts)!==3) return null;
  $months=['JAN'=>1,'FEB'=>2,'MAR'=>3,'APR'=>4,'MEI'=>5,'JUN'=>6,'JUL'=>7,'AGT'=>8,'SEP'=>9,'OKT'=>10,'NOV'=>11,'DES'=>12];
  $m=is_numeric($parts[1])?(int)$parts[1]:($months[strtoupper($parts[1])]??1);
  $y=strlen($parts[2])===2?'20'.$parts[2]:$parts[2];
  return sprintf('%04d-%02d-%02d',(int)$y,$m,(int)$parts[0]);
 }
 /** @return array{status:int,body:array} */
 public function sync(string $nop, int $tahun, ?int $actorId=null): array {
  $clean=preg_replace('/\D/','',$nop);
  if (strlen($clean)!==18) return ['status'=>400,'body'=>['success'=>false,'error'=>'NOP harus 18 digit angka.']];
  $config=VillageConfig::current();
  if (!$config->enable_bapenda_sync) return ['status'=>403,'body'=>['success'=>false,'error'=>'Fitur Sinkronisasi Bapenda sedang dinonaktifkan oleh Admin.']];
  $records=TaxData::where('tahun',$tahun)->whereIn('nop',[$nop,$clean,self::dottedNop($clean)])->get();
  if ($records->isEmpty()) return ['status'=>404,'body'=>['success'=>false,'error'=>'Data pajak tidak ditemukan untuk NOP dan tahun tersebut.']];
  $unpaid=$records->where('payment_status','!=','LUNAS');
  if ($unpaid->isEmpty()) return ['status'=>200,'body'=>['success'=>true,'isPaid'=>true,'message'=>'Data sudah berstatus LUNAS di sistem desa.']];
  $url=$config->bapenda_url ?: self::jombangUrl($clean);
  if (!PublicHttpsUrl::ok($url)) return ['status'=>502,'body'=>['success'=>false,'error'=>'URL Bapenda tidak valid (wajib HTTPS publik).']];
  try {
   $resp=Http::timeout(20)->withHeaders(['User-Agent'=>'Mozilla/5.0','Accept'=>'text/html'])->get($url);
  } catch (\Throwable $e) {
   return ['status'=>502,'body'=>['success'=>false,'error'=>'Server Bapenda sedang tidak dapat diakses.']];
  }
  if (!$resp->successful()) return ['status'=>502,'body'=>['success'=>false,'error'=>'Gagal terhubung ke server Bapenda.']];
  $parsed=self::parseHtml($resp->body(),$tahun);
  if (!$parsed['is_paid']) return ['status'=>200,'body'=>['success'=>true,'isPaid'=>false,'message'=>'Di Bapenda belum tercatat lunas.']];
  foreach ($unpaid as $tax) {
   $this->payments->update($tax,['payment_status'=>'LUNAS','pembayaran'=>$tax->ketetapan,
    'tanggal_bayar'=>$parsed['date']??now()->toDateString(),'tempat_bayar'=>'Bapenda (Auto-Sync)'],null,'BAPENDA_SYNC');
  }
  AuditLog::record('PUBLIC_BAPENDA_SYNC','TaxData',$records->first()->nama_wp,"Auto-Sync Bapenda: NOP $clean telah LUNAS",$actorId);
  return ['status'=>200,'body'=>['success'=>true,'isPaid'=>true,'message'=>'Lunas di Bapenda, data desa diperbarui.','date'=>$parsed['date']]];
 }
}
