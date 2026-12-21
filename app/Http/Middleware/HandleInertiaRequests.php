<?php
namespace App\Http\Middleware;
use App\Models\{AppNotification,VillageConfig};
use Illuminate\Http\Request;
use Inertia\Middleware;
class HandleInertiaRequests extends Middleware {
 protected $rootView='app';
 public function version(Request $request): ?string { return parent::version($request); }
 public function share(Request $request): array {
  $u=$request->user();
  return [...parent::share($request),
   'auth'=>['user'=>$u?$u->only(['id','name','username','role','dusun','rt','rw','phone_number'])
     +['has_avatar'=>(bool)$u->avatar_path,'has_signature'=>(bool)$u->signature_path]:null],
   'notificationsUnread'=>fn()=>AppNotification::unreadCount($request->user()?->id),
   'village'=>fn()=>VillageConfig::current()->only(['nama_desa','kecamatan','kabupaten','tahun_pajak','jatuh_tempo','show_nominal_pajak','show_receipt_public','enable_public_gis','admin_fee','epay_url','map_center_lat','map_center_lng']),
   'flash'=>['success'=>fn()=>$request->session()->get('success'),'error'=>fn()=>$request->session()->get('error'),
    'submission_code'=>fn()=>$request->session()->get('submission_code'),
    'submission_type'=>fn()=>$request->session()->get('submission_type')],
  ];
 }
}
