<?php
namespace App\Http\Middleware;
use App\Models\VillageConfig;
use Illuminate\Http\Request;
use Inertia\Middleware;
class HandleInertiaRequests extends Middleware {
 protected $rootView='app';
 public function version(Request $request): ?string { return parent::version($request); }
 public function share(Request $request): array {
  return [...parent::share($request),
   'auth'=>['user'=>$request->user()?->only(['id','name','username','role','dusun','rt','rw'])],
   'village'=>fn()=>VillageConfig::current()->only(['nama_desa','kecamatan','kabupaten','tahun_pajak','jatuh_tempo','show_nominal_pajak','show_receipt_public','admin_fee']),
   'flash'=>['success'=>fn()=>$request->session()->get('success'),'error'=>fn()=>$request->session()->get('error')],
  ];
 }
}
