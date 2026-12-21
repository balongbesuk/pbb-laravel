<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Token push Expo per perangkat mobile (tabel expo_push_tokens). */
class ExpoPushToken extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['last_seen_at'=>'datetime']; }
 public function user(){return $this->belongsTo(User::class);}
}
