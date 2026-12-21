<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{AppNotification,AuditLog,MobileSyncOperation,MobileToken,TaxData,TransferRequest,User,VillageConfig};
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** API mobile petugas, bentuk respons kompatibel APK Next.js ({success,data,magicToken}). */
class MobileController extends Controller {
 private function taxArray(TaxData $t): array {
  return ['id'=>$t->id,'nop'=>$t->nop,'namaWp'=>$t->nama_wp,'alamatObjek'=>$t->alamat_objek,
   'luasTanah'=>$t->luas_tanah,'luasBangunan'=>$t->luas_bangunan,'ketetapan'=>$t->ketetapan,
   'pembayaran'=>$t->pembayaran,'sisaTagihan'=>$t->sisa_tagihan,'tanggalBayar'=>$t->tanggal_bayar?->format('Y-m-d'),
   'tempatBayar'=>$t->tempat_bayar,'tahun'=>$t->tahun,'dusun'=>$t->dusun,'rt'=>$t->rt,'rw'=>$t->rw,
   'paymentStatus'=>$t->payment_status,'penarikId'=>$t->penarik_id,
   'updatedAt'=>$t->updated_at?->toIso8601String(),'createdAt'=>$t->created_at?->toIso8601String()];
 }
 private function authUser(Request $r): ?User {
  $token=$r->bearerToken() ?: $r->header('x-mobile-token');
  if (!$token) return null;
  $row=MobileToken::where('token_hash',hash('sha256',$token))
   ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->first();
  if (!$row) return null;
  $row->update(['last_used_at'=>now()]);
  $u=$row->user;
  return ($u && in_array($u->role,['ADMIN','PENARIK'],true) && !$u->must_change_password) ? $u : null;
 }
 private function unauth() { return response()->json(['success'=>false,'error'=>'Tidak terautentikasi.'],401); }

 public function connect() {
  $c=VillageConfig::current();
  return response()->json(['success'=>true,'data'=>['namaDesa'=>$c->nama_desa,'tahunPajak'=>$c->tahun_pajak,
   'enablePbbMobile'=>$c->featureEnabled('enable_pbb_mobile'),'enablePush'=>$c->featureEnabled('enable_push')]]);
 }
 public function health() { return response()->json(['success'=>true,'status'=>'ok']); }
 public function login(Request $r) {
  $c=VillageConfig::current();
  if (!$c->featureEnabled('enable_pbb_mobile')) return response()->json(['success'=>false,'error'=>'Login PBB Mobile sedang dinonaktifkan oleh admin desa.'],403);
  $d=$r->validate(['username'=>'required|string','password'=>'required|string']);
  $u=User::where('username',trim($d['username']))->first();
  if (!$u || !Hash::check($d['password'],$u->password)) return response()->json(['success'=>false,'error'=>'Kredensial tidak valid'],401);
  if (!in_array($u->role,['ADMIN','PENARIK'],true)) return response()->json(['success'=>false,'error'=>'Akun ini tidak memiliki akses PBB Mobile.'],403);
  if ($u->must_change_password) return response()->json(['success'=>false,'error'=>'Wajib ganti password dulu di web.'],403);
  $token=Str::random(64);
  MobileToken::create(['user_id'=>$u->id,'token_hash'=>hash('sha256',$token),'expires_at'=>now()->addDays(90)]);
  AuditLog::record('MOBILE_LOGIN','User',$u->username,null,$u->id);
  return response()->json(['success'=>true,'magicToken'=>$token,
   'user'=>['id'=>$u->id,'name'=>$u->name,'username'=>$u->username,'role'=>$u->role,'avatarUrl'=>null,'dusun'=>$u->dusun],
   'villageConfig'=>['bapendaUrl'=>$c->bapenda_url,'bapendaPaymentUrl'=>$c->bapenda_payment_url,
    'enableBapendaPayment'=>(bool)$c->enable_bapenda_payment,'bapendaRegionName'=>$c->bapenda_region_name?:'Bapenda',
    'isJombangBapenda'=>(bool)$c->is_jombang_bapenda,'enableBapendaSync'=>(bool)$c->enable_bapenda_sync]]);
 }
 public function taxpayers(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  $q=TaxData::visibleTo($u)->where('tahun',$tahun)
   ->when($r->q,fn($x,$v)=>$x->where(fn($y)=>$y->where('nama_wp','like',"%$v%")->orWhere('nop','like',"%$v%")->orWhere('dusun','like',"%$v%")))
   ->when($r->status,fn($x,$v)=>$x->where('payment_status',$v))
   ->orderByRaw("case payment_status when 'BELUM_LUNAS' then 0 else 1 end")->orderBy('nama_wp');
  $limit=min(5000,max(1,(int)$r->integer('limit',5000)));
  $rows=$q->limit($limit)->get();
  return response()->json(['success'=>true,'data'=>$rows->map(fn($t)=>$this->taxArray($t))->values(),'total'=>$rows->count()]);
 }
 public function tax(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $nop=preg_replace('/\D/','',(string)$r->query('nop'));
  $t=TaxData::visibleTo($u)->where(fn($q)=>$q->where('nop',$r->query('nop'))->orWhere('nop','like',"%$nop%"))
   ->orderByDesc('tahun')->first();
  if (!$t) return response()->json(['success'=>false,'error'=>'Data tidak ditemukan'],404);
  $c=VillageConfig::current();
  return response()->json(['success'=>true,'data'=>$this->taxArray($t),
   'villageConfig'=>['enableBapendaSync'=>(bool)$c->enable_bapenda_sync,'bapendaUrl'=>$c->bapenda_url]]);
 }
 public function status(Request $r, PaymentService $svc) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $d=$r->validate(['taxId'=>'required|integer','status'=>'required|in:LUNAS,BELUM_LUNAS,TIDAK_TERBIT,SUSPEND',
   'clientOpId'=>'nullable|string|max:100','baseStatus'=>'nullable|in:LUNAS,BELUM_LUNAS,TIDAK_TERBIT,SUSPEND',
   'baseUpdatedAt'=>'nullable|string','queuedAt'=>'nullable|string']);
  $tax=TaxData::find($d['taxId']);
  if (!$tax) return response()->json(['success'=>false,'error'=>'Data Wajib Pajak tidak ditemukan'],404);
  if ($u->role==='PENARIK' && $tax->penarik_id!==$u->id)
   return response()->json(['success'=>false,'error'=>'Anda tidak diperbolehkan mengubah data milik penarik lain.'],403);
  if (!empty($d['clientOpId'])) {
   $existing=MobileSyncOperation::where('client_op_id',$d['clientOpId'])->first();
   if ($existing) {
    if ($existing->user_id!==$u->id || $existing->tax_id!==$tax->id || $existing->status!==$d['status'])
     return response()->json(['success'=>false,'code'=>'IDEMPOTENCY_MISMATCH','error'=>'clientOpId sudah dipakai untuk operasi lain.'],409);
    if ($existing->outcome==='CONFLICT')
     return response()->json(['success'=>false,'code'=>'SYNC_CONFLICT','error'=>'Data di server sudah berubah. Antrean tidak diterapkan.','data'=>$this->taxArray($tax)],409);
    return response()->json(['success'=>true,'duplicate'=>true,'message'=>'Operasi sudah diterima server.','data'=>$this->taxArray($tax)]);
   }
  }
  $recordOp=function(string $outcome) use ($d,$u,$tax){
   if(!empty($d['clientOpId'])) MobileSyncOperation::create(['client_op_id'=>$d['clientOpId'],'user_id'=>$u->id,'tax_id'=>$tax->id,'status'=>$d['status'],'outcome'=>$outcome]);
  };
  if ($tax->payment_status===$d['status']) { $recordOp('ALREADY');
   return response()->json(['success'=>true,'alreadyApplied'=>true,'message'=>'Status sudah sama di server.','data'=>$this->taxArray($tax)]); }
  // konflik: server berubah sejak petugas melihat data, tujuan belum tercapai
  if (!empty($d['baseStatus']) && $tax->payment_status!==$d['baseStatus']) { $recordOp('CONFLICT');
   return response()->json(['success'=>false,'code'=>'SYNC_CONFLICT',
    'error'=>'Data di server sudah berubah menjadi '.$tax->payment_status.'. Antrean tidak diterapkan.','data'=>$this->taxArray($tax)],409); }
  $queued=!empty($d['queuedAt'])?date('Y-m-d',strtotime($d['queuedAt'])):null;
  $svc->update($tax,['payment_status'=>$d['status'],
   'pembayaran'=>$d['status']==='LUNAS'?$tax->ketetapan:0,
   'tanggal_bayar'=>$d['status']==='LUNAS'?($queued?:now()->toDateString()):null,
   'tempat_bayar'=>$tax->tempat_bayar],$u,'MOBILE');
  $recordOp('APPLIED');
  AuditLog::record('UPDATE_STATUS_MOBILE','TaxData',$tax->nama_wp,'Status menjadi '.$d['status'],$u->id);
  return response()->json(['success'=>true,'message'=>'Status berhasil diubah menjadi '.$d['status'],'data'=>$this->taxArray($tax->refresh())]);
 }
 public function dashboard(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  $base=TaxData::visibleTo($u)->where('tahun',$tahun);
  return response()->json(['success'=>true,'data'=>[
   'total'=>(clone $base)->count(),'lunas'=>(clone $base)->where('payment_status','LUNAS')->count(),
   'belumLunas'=>(clone $base)->where('payment_status','BELUM_LUNAS')->count(),
   'totalKetetapan'=>(float)(clone $base)->sum('ketetapan'),
   'totalPembayaran'=>(float)(clone $base)->sum('pembayaran')]]);
 }
 public function officers(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  return response()->json(['success'=>true,'data'=>User::whereIn('role',['ADMIN','PENARIK'])->orderBy('name')
   ->get(['id','name','username','role','dusun'])]);
 }
 public function transfer(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $d=$r->validate(['taxId'=>'required|integer','receiverId'=>'required|integer','type'=>'nullable|string','message'=>'nullable|string']);
  $tax=TaxData::find($d['taxId']); if(!$tax) return response()->json(['success'=>false,'error'=>'Data tidak ditemukan'],404);
  if ($u->role==='PENARIK' && $tax->penarik_id!==$u->id) return response()->json(['success'=>false,'error'=>'Bukan data wilayah Anda.'],403);
  $t=TransferRequest::create(['tax_data_id'=>$tax->id,'sender_id'=>$u->id,'receiver_id'=>$d['receiverId'],
   'type'=>$d['type']??'GIVE','message'=>$d['message']??null,'status'=>'PENDING']);
  AuditLog::record('TRANSFER_CREATE','TransferRequest',(string)$t->id,$tax->nop,$u->id);
  AppNotification::notify([$t->receiver_id],'Permintaan transfer WP',
   $tax->nama_wp.' ('.$tax->nop.') menunggu persetujuan Anda.','/transfer');
  return response()->json(['success'=>true,'data'=>['id'=>$t->id,'status'=>$t->status]]);
 }
 public function transferResponse(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $d=$r->validate(['requestId'=>'required|integer','status'=>'required|in:ACCEPTED,REJECTED']);
  $t=TransferRequest::find($d['requestId']); if(!$t) return response()->json(['success'=>false,'error'=>'Transfer tidak ditemukan'],404);
  if ($t->receiver_id!==$u->id && $u->role!=='ADMIN') return response()->json(['success'=>false,'error'=>'Bukan penerima transfer.'],403);
  if ($t->status!=='PENDING') return response()->json(['success'=>false,'error'=>'Transfer sudah diproses.'],422);
  if ($d['status']==='ACCEPTED') $t->tax->update(['penarik_id'=>$t->receiver_id]);
  $t->update(['status'=>$d['status']]);
  AuditLog::record('TRANSFER_'.$d['status'],'TransferRequest',(string)$t->id,$t->tax->nop,$u->id);
  if ($t->sender_id!==$u->id)
   AppNotification::notify([$t->sender_id],'Transfer WP '.$d['status'],
    $t->tax->nama_wp.' ('.$t->tax->nop.') '.strtolower($d['status']).' oleh '.$u->name.'.','/transfer');
  return response()->json(['success'=>true,'data'=>['id'=>$t->id,'status'=>$t->status]]);
 }
 public function logs(Request $r) {
  $u=$this->authUser($r); if(!$u) return $this->unauth();
  $page=max(1,(int)$r->integer('page',1)); $limit=min(100,max(1,(int)$r->integer('limit',20)));
  $q=AuditLog::when($u->role!=='ADMIN',fn($x)=>$x->where('actor_id',$u->id))->latest();
  $total=$q->count(); $rows=$q->forPage($page,$limit)->get();
  return response()->json(['success'=>true,'data'=>$rows,'hasMore'=>($page*$limit)<$total]);
 }
}
