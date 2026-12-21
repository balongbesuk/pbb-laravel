<?php
namespace App\Services;
use App\Models\PaymentLedger;
use App\Models\TaxData;
use App\Models\User;
use Illuminate\Support\Facades\DB;
class PaymentService {
 public function update(TaxData $tax, array $data, ?User $actor, string $source='MANUAL'): TaxData {
  return DB::transaction(function() use ($tax,$data,$actor,$source) {
   $before=$tax->replicate();
   $status=$data['payment_status'];
   $ketetapan=(float)($data['ketetapan'] ?? $tax->ketetapan);
   $denda=(float)($data['denda'] ?? $tax->denda);
   $total=$ketetapan+$denda;
   if ($status==='LUNAS') {
    $bayar=(float)($data['pembayaran'] ?? $total);
    if ($bayar<=0) $bayar=$total;
    $sisa=max(0,$total-$bayar); $lebih=max(0,$bayar-$total);
    if ($sisa>0) $status='BELUM_LUNAS';
   } else {
    $bayar=(float)($data['pembayaran'] ?? 0); $sisa=max(0,$total-$bayar); $lebih=max(0,$bayar-$total);
   }
   $tax->fill(['payment_status'=>$status,'pembayaran'=>$bayar,'sisa_tagihan'=>$sisa,'lebih_bayar'=>$lebih,
    'tanggal_bayar'=>$status==='LUNAS' ? ($data['tanggal_bayar'] ?? now()->toDateString()) : ($data['tanggal_bayar'] ?? null),
    'tempat_bayar'=>$data['tempat_bayar'] ?? $tax->tempat_bayar])->save();
   PaymentLedger::create(['tax_data_id'=>$tax->id,'nop'=>$tax->nop,'tahun'=>$tax->tahun,'nama_wp'=>$tax->nama_wp,
    'from_status'=>$before->payment_status,'to_status'=>$tax->payment_status,
    'amount_before'=>$before->pembayaran??0,'amount_after'=>$tax->pembayaran,
    'sisa_before'=>$before->sisa_tagihan??0,'sisa_after'=>$tax->sisa_tagihan,
    'tanggal_bayar'=>$tax->tanggal_bayar,'tempat_bayar'=>$tax->tempat_bayar,
    'source'=>$source,'actor_id'=>$actor?->id]);
   return $tax->refresh();
  });
 }
}
