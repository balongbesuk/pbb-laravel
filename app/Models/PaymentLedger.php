<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentLedger extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['tanggal_bayar'=>'date:Y-m-d']; }
 public function taxData() { return $this->belongsTo(TaxData::class); }
 public function actor() { return $this->belongsTo(User::class,'actor_id'); }
}
