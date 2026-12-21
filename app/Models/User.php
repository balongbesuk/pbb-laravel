<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
#[Fillable(['name','username','email','phone_number','password','role','dusun','rt','rw','must_change_password','avatar_path','signature_path'])]
#[Hidden(['password','remember_token'])]
class User extends Authenticatable {
 use HasFactory, Notifiable;
 protected function casts(): array { return ['email_verified_at'=>'datetime','password'=>'hashed','must_change_password'=>'boolean']; }
 public function taxData() { return $this->hasMany(TaxData::class,'penarik_id'); }
 public function pushSubscriptions() { return $this->hasMany(PushSubscription::class); }
 public function appNotifications() { return $this->hasMany(AppNotification::class)->latest(); }
 public function isAdmin(): bool { return $this->role==='ADMIN'; }
 public function canMutatePayment(): bool { return in_array($this->role,['ADMIN','PENARIK'],true); }
}
