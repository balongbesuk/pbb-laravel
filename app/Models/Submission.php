<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Submission extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['data'=>'array']; }
 public function processor(){return $this->belongsTo(User::class,'processed_by');}
}
