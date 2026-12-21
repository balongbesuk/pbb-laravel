<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class TransferRequest extends Model {
 protected $guarded=[];
 public function tax(){return $this->belongsTo(TaxData::class,'tax_data_id');}
 public function sender(){return $this->belongsTo(User::class,'sender_id');}
 public function receiver(){return $this->belongsTo(User::class,'receiver_id');}
}
