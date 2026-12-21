<?php
namespace App\Http\Controllers;
use App\Models\AppNotification;
use Illuminate\Http\Request;
/** Daftar notifikasi in-app milik pengguna login + tandai dibaca. */
class AppNotificationController extends Controller {
 public function markRead(Request $r, AppNotification $notification) {
  abort_if($notification->user_id!==$r->user()->id,403);
  if (!$notification->read_at) $notification->update(['read_at'=>now()]);
  // "Buka": lanjut ke tautan internal notifikasi; selain itu tetap di halaman.
  if ($r->boolean('buka') && $notification->url
      && str_starts_with($notification->url,'/') && !str_starts_with($notification->url,'//'))
   return redirect($notification->url);
  return back()->with('success','Notifikasi ditandai dibaca.');
 }
 public function markAllRead(Request $r) {
  $n=AppNotification::where('user_id',$r->user()->id)->unread()->update(['read_at'=>now()]);
  return back()->with('success',"$n notifikasi ditandai dibaca.");
 }
}
