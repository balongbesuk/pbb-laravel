<?php
namespace App\Http\Controllers;
use App\Models\{AppNotification,PushSubscription};
use App\Services\PushNotifier;
use Illuminate\Http\Request;
use Inertia\Inertia;
class PushController extends Controller {
 public function index(Request $r) {
  return Inertia::render('Notifications',[
   'items'=>AppNotification::where('user_id',$r->user()->id)->latest()->paginate(25),
   'unreadCount'=>AppNotification::unreadCount($r->user()->id),
   'configured'=>PushNotifier::configured(),
   'publicKey'=>config('services.vapid.public_key'),
   'subscriptions'=>$r->user()->role==='ADMIN'
     ? PushSubscription::with('user:id,name')->latest()->get(['id','user_id','user_agent','created_at'])
     : PushSubscription::where('user_id',$r->user()->id)->latest()->get(['id','user_id','user_agent','created_at']),
  ]);
 }
 public function subscribe(Request $r) {
  $d=$r->validate(['endpoint'=>'required|url|max:500','keys.p256dh'=>'required|string|max:255','keys.auth'=>'required|string|max:255']);
  // endpoint push harus https (localhost untuk uji lokal)
  $host=parse_url($d['endpoint'],PHP_URL_HOST);
  abort_unless(\App\Services\PublicHttpsUrl::ok($d['endpoint'])
   ||in_array($host,['localhost','127.0.0.1'],true),422,'Endpoint push harus HTTPS publik.');
  PushSubscription::updateOrCreate(['endpoint'=>$d['endpoint']],[
   'user_id'=>$r->user()->id,'p256dh'=>$d['keys']['p256dh'],'auth'=>$d['keys']['auth'],
   'user_agent'=>mb_substr((string)$r->userAgent(),0,255)]);
  return response()->json(['success'=>true]);
 }
 public function unsubscribe(Request $r) {
  $d=$r->validate(['endpoint'=>'required|string|max:500']);
  PushSubscription::where('user_id',$r->user()->id)->where('endpoint',$d['endpoint'])->delete();
  return response()->json(['success'=>true]);
 }
 public function test(Request $r) {
  abort_unless(PushNotifier::configured(),422,'Kunci VAPID belum diisi di .env (php artisan push:vapid).');
  $res=PushNotifier::sendToUsers([$r->user()->id],'PBB Manager','Notifikasi uji dari PBB Manager.','/dashboard');
  return back()->with($res['sent']?'success':'error',
   $res['sent']?"Notifikasi uji terkirim ke {$res['sent']} perangkat.":"Tidak ada perangkat menerima (gagal {$res['failed']}). Aktifkan dulu di perangkat ini.");
 }
}
