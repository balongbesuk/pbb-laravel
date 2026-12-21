<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Notifikasi in-app per pengguna (tabel app_notifications). */
class AppNotification extends Model {
 protected $guarded=[];
 protected function casts(): array { return ['read_at'=>'datetime']; }
 public function user() { return $this->belongsTo(User::class); }
 public function scopeUnread($q) { return $q->whereNull('read_at'); }
 /** Buat notifikasi untuk banyak pengguna sekaligus; id duplikat/kosong diabaikan. */
 public static function notify(array $userIds, string $title, ?string $body=null, ?string $url=null): int {
  $ids=collect($userIds)->map(fn($i)=>(int)$i)->filter()->unique()->values();
  if ($ids->isEmpty()) return 0;
  $now=now();
  static::insert($ids->map(fn($id)=>['user_id'=>$id,'title'=>$title,'body'=>$body,'url'=>$url,
   'created_at'=>$now,'updated_at'=>$now])->all());
  return $ids->count();
 }
 public static function unreadCount(?int $userId): int {
  if (!$userId) return 0;
  try { return static::where('user_id',$userId)->unread()->count(); }
  catch (\Throwable) { return 0; } // tabel belum termigrasi (mis. saat update): badge diam
 }
}
