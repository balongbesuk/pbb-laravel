<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TaxData extends Model {
 protected $table='tax_data';
 protected $guarded=[];
 protected function casts(): array { return ['tanggal_bayar'=>'date:Y-m-d','tahun'=>'integer']; }
 public function penarik() { return $this->belongsTo(User::class,'penarik_id'); }
 public function ledger() { return $this->hasMany(PaymentLedger::class)->latest(); }
 public function scopeVisibleTo($q, User $u) { return $u->role==='PENARIK' ? $q->where('penarik_id',$u->id) : $q; }
}
