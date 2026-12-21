<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AuditLog extends Model {
 protected $guarded=[];
 public function actor(){return $this->belongsTo(User::class,'actor_id');}
 public static function record(string $action, ?string $entity=null, ?string $label=null, ?string $details=null, ?int $actorId=null): void {
  static::create(['action'=>$action,'entity'=>$entity,'entity_label'=>$label,'details'=>$details,'actor_id'=>$actorId]);
 }
}
