<?php
namespace App\Http\Controllers;
use App\Models\TaxData;
use App\Models\VillageConfig;
use App\Services\SimplePdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
class ReceiptController extends Controller {
 private function authorizeReceipt(Request $request, TaxData $tax): VillageConfig {
  $cfg=VillageConfig::current();
  $allowed=$request->user() || ($cfg->show_receipt_public && $request->session()->get('pin_verified.'.$tax->id));
  abort_unless($allowed,401,'Verifikasi PIN NOP diperlukan.');
  abort_if($tax->payment_status!=='LUNAS',422,'Kwitansi hanya untuk data lunas.');
  return $cfg;
 }
 public function __invoke(Request $request, TaxData $tax) {
  $cfg=$this->authorizeReceipt($request,$tax);
  $tax->load('penarik:id,name,signature_path');
  $tax->penarik?->setAttribute('has_signature',(bool)$tax->penarik->signature_path);
  $tax->penarik?->makeHidden('signature_path');
  return Inertia::render('Receipt',['tax'=>$tax,'config'=>$cfg,
   'hasEsppt'=>(bool)EspptController::archiveFor($tax)]);
 }
 public function pdf(Request $request, TaxData $tax) {
  $cfg=$this->authorizeReceipt($request,$tax);
  $tax->load('penarik:id,name,signature_path');
  $rp=fn($n)=>'Rp'.number_format((float)$n,0,',','.');
  $row=fn($k,$v)=>['text'=>str_pad($k,18).': '.$v,'size'=>11,'gap'=>18];
  $signature=null;
  if ($tax->penarik?->signature_path && Storage::disk('local')->exists($tax->penarik->signature_path))
   $signature=SimplePdf::jpegFromImage(Storage::disk('local')->get($tax->penarik->signature_path));
  $pdf=SimplePdf::text([
   ['text'=>'PEMERINTAH DESA '.strtoupper($cfg->nama_desa),'size'=>11,'align'=>'center'],
   ['text'=>'Kecamatan '.$cfg->kecamatan.' - Kabupaten '.$cfg->kabupaten,'size'=>10,'align'=>'center','gap'=>26],
   ['text'=>'BUKTI PEMBAYARAN PBB','size'=>16,'bold'=>true,'align'=>'center'],
   ['text'=>'Tahun Pajak '.$tax->tahun,'size'=>11,'align'=>'center','gap'=>30],
   $row('NOP',$tax->nop),$row('Nama WP',$tax->nama_wp),$row('Alamat Objek',$tax->alamat_objek),
   $row('Luas','Tanah '.$tax->luas_tanah.' m2 - Bangunan '.$tax->luas_bangunan.' m2'),
   $row('Ketetapan',$rp($tax->ketetapan)),$row('Denda',$rp($tax->denda)),
   $row('Dibayar',$rp($tax->pembayaran)),$row('Tanggal Bayar',$tax->tanggal_bayar?->format('d-m-Y')??'-'),
   $row('Tempat Bayar',$tax->tempat_bayar??'-'),$row('Petugas',$tax->penarik?->name??'-'),
   ['text'=>'','gap'=>16],
   ['text'=>'L U N A S','size'=>18,'bold'=>true,'align'=>'center','gap'=>34],
   ['text'=>'Petugas Penarik,','size'=>11,'align'=>'right','gap'=>4],
   ...($signature?[['image'=>$signature,'width'=>150,'height'=>56,'align'=>'right','gap'=>2]]:[['text'=>'','gap'=>40]]),
   ['text'=>$tax->penarik?->name??'-','size'=>11,'bold'=>true,'align'=>'right','gap'=>26],
   ['text'=>'Dokumen ini dibuat dari PBB Manager Desa '.$cfg->nama_desa.'.','size'=>9,'align'=>'center'],
   ['text'=>'Simpan sebagai bukti pembayaran.','size'=>9,'align'=>'center'],
  ],419.53,595.28,36); // A5 portrait, cukup untuk kwitansi
  return response($pdf,200,['Content-Type'=>'application/pdf',
   'Content-Disposition'=>'attachment; filename="kwitansi-'.preg_replace('/\D/','',$tax->nop).'-'.$tax->tahun.'.pdf"']);
 }
}
