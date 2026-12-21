<?php
namespace App\Http\Controllers;
use App\Models\{AppNotification,ArchiveFile,AuditLog,ExpoPushToken,MobileToken,PaymentLedger,TaxData,User,VillageConfig};
use App\Services\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,RateLimiter,Storage};
use Inertia\Inertia;

/**
 * Backend paritas fitur versi Next.js yang belum ada di Laravel.
 * Route TIDAK didaftarkan di sini — integrasi route menyusul (lihat nama method).
 * Kelompok method:
 *  - Web (auth session): dhkpTemplateCsv, dhkpTemplateXlsx, paymentHistory,
 *    dashboardTrend, bulkDeleteTaxByYear, archiveClear.
 *  - Publik (tanpa login, tersensor + rate limit di dalam method):
 *    publicRecentPayments, publicRegionUnpaid, mobilePublicUnmask.
 *  - Mobile petugas (token MobileToken, bentuk {success,data} seperti
 *    Api\MobileController): mobileNotifications, mobileNotificationRead,
 *    mobileNotificationsReadAll, mobilePushRegister, mobilePushUnregister.
 */
class ParityController extends Controller {
 // Kolom sama persis dengan ekspor TaxDataController::export agar file hasil
 // template bisa langsung diimpor kembali lewat TaxDataController::import.
 private const DHKP_HEADERS=['nop','nama_wp','alamat_objek','luas_tanah','luas_bangunan',
  'ketetapan','denda','pembayaran','sisa_tagihan','tanggal_bayar','tempat_bayar',
  'tahun','dusun','rt','rw','payment_status'];

 private function dhkpExampleRows(): array {
  $tahun=VillageConfig::current()->tahun_pajak;
  return [
   ['35.17.118.001.001-0001.0','CONTOH NAMA WP','Krajan RT 001 RW 001',200,80,150000,0,0,150000,'','',$tahun,'Krajan','001','001','BELUM_LUNAS'],
   ['35.17.118.001.001-0002.0','CONTOH WP LUNAS','Sumberjo RT 002 RW 001',150,60,100000,0,100000,0,$tahun.'-08-01','Balai Desa',$tahun,'Sumberjo','002','001','LUNAS'],
  ];
 }
 private function requireOfficer(Request $r): User {
  $u=$r->user();
  abort_unless($u && in_array($u->role,['ADMIN','PENARIK'],true),403,'Peran Anda tidak diizinkan.');
  return $u;
 }
 private function requireAdmin(Request $r): User {
  $u=$r->user();
  abort_unless($u && $u->isAdmin(),403,'Hanya admin.');
  return $u;
 }

 // --- Template DHKP (unduh) ---
 public function dhkpTemplateCsv(Request $r) {
  $this->requireOfficer($r);
  $rows=array_merge([self::DHKP_HEADERS],$this->dhkpExampleRows());
  return response()->streamDownload(function() use($rows){
   $o=fopen('php://output','w');
   foreach($rows as $row) fputcsv($o,$row,';');
   fclose($o);
  },'template-dhkp.csv',['Content-Type'=>'text/csv']);
 }
 public function dhkpTemplateXlsx(Request $r) {
  $this->requireOfficer($r);
  $rows=array_merge([self::DHKP_HEADERS],$this->dhkpExampleRows());
  return response(XlsxWriter::make($rows,[24,24,30,12,14,14,10,14,14,13,14,8,14,6,6,15]),200,[
   'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
   'Content-Disposition'=>'attachment; filename="template-dhkp.xlsx"']);
 }

 // --- Riwayat pembayaran (ledger) sebagai props Inertia ---
 /** Props siap pakai untuk halaman Inertia (mis. PaymentHistory). */
 public function paymentHistoryProps(Request $r): array {
  $u=$this->requireOfficer($r);
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  $q=PaymentLedger::with(['actor:id,name','taxData:id,dusun,rt,rw'])
   ->where('tahun',$tahun)
   // PENARIK hanya melihat riwayat tindakannya sendiri (sama seperti Dashboard).
   ->when($u->role==='PENARIK',fn($x)=>$x->where('actor_id',$u->id))
   ->when($r->q,fn($x,$v)=>$x->where(fn($y)=>$y->where('nama_wp','like',"%$v%")->orWhere('nop','like',"%$v%")))
   ->when($r->status,fn($x,$v)=>$x->where('to_status',$v))
   ->when($r->source,fn($x,$v)=>$x->where('source',$v))
   ->when($r->dari,fn($x,$v)=>$x->whereDate('created_at','>=',$v))
   ->when($r->sampai,fn($x,$v)=>$x->whereDate('created_at','<=',$v));
  $summary=[
   'total'=>(clone $q)->count(),
   'lunas'=>(clone $q)->where('to_status','LUNAS')->count(),
   'belumLunas'=>(clone $q)->where('to_status','BELUM_LUNAS')->count(),
   // Uang masuk = kenaikan pembayaran tercatat (delta positif saja).
   'totalMasuk'=>(float)(clone $q)->selectRaw('coalesce(sum(case when amount_after>amount_before then amount_after-amount_before else 0 end),0) s')->value('s'),
  ];
  $rows=(clone $q)->latest()->paginate(25)->withQueryString()
   ->through(fn(PaymentLedger $l)=>[
    'id'=>$l->id,'nop'=>$l->nop,'nama_wp'=>$l->nama_wp,'tahun'=>$l->tahun,
    'from_status'=>$l->from_status,'to_status'=>$l->to_status,
    'amount_before'=>(float)$l->amount_before,'amount_after'=>(float)$l->amount_after,
    'sisa_before'=>(float)$l->sisa_before,'sisa_after'=>(float)$l->sisa_after,
    'tanggal_bayar'=>$l->tanggal_bayar?->format('Y-m-d'),'tempat_bayar'=>$l->tempat_bayar,
    'source'=>$l->source,'actor'=>$l->actor?->name,
    'wilayah'=>$l->taxData?trim(($l->taxData->dusun?"Dusun {$l->taxData->dusun}":'')
      .($l->taxData->rt?" RT {$l->taxData->rt}":'').($l->taxData->rw?" RW {$l->taxData->rw}":'')) ?: null:null,
    'created_at'=>$l->created_at?->format('Y-m-d H:i'),
   ]);
  return ['rows'=>$rows,'ledger'=>$rows,'summary'=>$summary,'tahun'=>$tahun,
   'filters'=>$r->only(['q','status','source','dari','sampai']),
   'tahunList'=>PaymentLedger::distinct()->orderByDesc('tahun')->pluck('tahun'),
   'sourceList'=>PaymentLedger::distinct()->orderBy('source')->pluck('source')];
 }
 public function paymentHistory(Request $r) {
  return Inertia::render('History',$this->paymentHistoryProps($r));
 }

 // --- Dashboard: tren pembayaran + rekap RT/RW ---
 /** Data siap pakai sebagai props Inertia maupun JSON dashboardTrend(). */
 public function dashboardTrendData(User $u,int $tahun): array {
  $base=TaxData::visibleTo($u);
  // Tren per bulan tahun terpilih dari ledger LUNAS (tanggal bayar, fallback waktu catat).
  $bulan=array_fill(1,12,['bulan'=>0,'jumlah'=>0,'total'=>0.0]);
  foreach($bulan as $i=>&$b) $b['bulan']=$i;
  unset($b);
  PaymentLedger::where('tahun',$tahun)->where('to_status','LUNAS')
   ->when($u->role==='PENARIK',fn($x)=>$x->where('actor_id',$u->id))
   ->get(['tanggal_bayar','created_at','amount_before','amount_after'])
   ->each(function($l) use(&$bulan){
    $d=$l->tanggal_bayar ?? $l->created_at;
    if (!$d) return;
    $m=(int)$d->format('n');
    $bulan[$m]['jumlah']++;
    $bulan[$m]['total']+=max(0.0,(float)$l->amount_after-(float)$l->amount_before);
   });
  $perTahun=(clone $base)->selectRaw("tahun,count(*) total,"
    ."sum(case when payment_status='LUNAS' then 1 else 0 end) lunas,"
    ."sum(ketetapan) target,sum(pembayaran) terbayar,sum(sisa_tagihan) sisa")
   ->groupBy('tahun')->orderBy('tahun')->get()
   ->map(fn($x)=>['tahun'=>(int)$x->tahun,'total'=>(int)$x->total,'lunas'=>(int)$x->lunas,
    'target'=>(float)$x->target,'terbayar'=>(float)$x->terbayar,'sisa'=>(float)$x->sisa,
    'persen'=>$x->total?round($x->lunas/$x->total*100,1):0])->values();
  $perRtRw=(clone $base)->where('tahun',$tahun)
   ->selectRaw("coalesce(dusun,'-') dusun,coalesce(rt,'-') rt,coalesce(rw,'-') rw,count(*) total,"
    ."sum(case when payment_status='LUNAS' then 1 else 0 end) lunas,"
    ."sum(case when payment_status='BELUM_LUNAS' then 1 else 0 end) belum,"
    ."sum(ketetapan) target,sum(pembayaran) terbayar,sum(sisa_tagihan) sisa")
   ->groupBy('dusun','rt','rw')->orderBy('dusun')->orderBy('rw')->orderBy('rt')->get()
   ->map(fn($x)=>['dusun'=>$x->dusun,'rt'=>$x->rt,'rw'=>$x->rw,'total'=>(int)$x->total,
    'lunas'=>(int)$x->lunas,'belum'=>(int)$x->belum,'target'=>(float)$x->target,
    'terbayar'=>(float)$x->terbayar,'sisa'=>(float)$x->sisa,
    'persen'=>$x->total?round($x->lunas/$x->total*100,1):0])->values();
  return ['tahun'=>$tahun,'trendBulanan'=>array_values($bulan),
   'perTahun'=>$perTahun,'perRtRw'=>$perRtRw];
 }
 public function dashboardTrend(Request $r) {
  $u=$this->requireOfficer($r);
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  return response()->json(['success'=>true,'data'=>$this->dashboardTrendData($u,$tahun)]);
 }

 // --- Publik tersensor (rate limit di dalam; route nanti boleh tambah throttle) ---
 private function maskNop(string $nop): string { $d=preg_replace('/\D/','',$nop); return strlen($d)>=4 ? substr($d,0,2).'.'.substr($d,2,2).'.XXX.XXX-XXXX.X' : 'XXX'; }
 private function maskName(string $name): string { $p=preg_split('/\s+/',trim($name)); return ($p[0]??'').(count($p)>1?' '.implode(' ',array_map(fn($x)=>mb_substr($x,0,1).'.',array_slice($p,1))):''); }
 private function wilayah(?TaxData $t): ?string {
  if (!$t) return null;
  return trim(($t->dusun?"Dusun {$t->dusun}":'').($t->rt?" RT {$t->rt}":'').($t->rw?" RW {$t->rw}":'')) ?: null;
 }
 /** true bila melewati batas (respons 429 siap kirim), selain itu catat 1 hit. */
 private function rateLimited(string $key,int $max,int $decaySeconds=60) {
  if (RateLimiter::tooManyAttempts($key,$max))
   return response()->json(['success'=>false,'error'=>'Terlalu banyak permintaan. Coba lagi nanti.'],429);
  RateLimiter::hit($key,$decaySeconds);
  return null;
 }

 public function publicRecentPayments(Request $r) {
  if ($res=$this->rateLimited('parity-recent:'.$r->ip(),30)) return $res;
  $cfg=VillageConfig::current();
  $limit=min(50,max(1,(int)$r->integer('limit',10)));
  $rows=PaymentLedger::with('taxData:id,dusun,rt,rw')->where('to_status','LUNAS')
   ->latest()->limit($limit)->get();
  return response()->json(['success'=>true,'data'=>$rows->map(fn($l)=>[
   'nama'=>$this->maskName((string)$l->nama_wp),'nop'=>$this->maskNop((string)$l->nop),
   'wilayah'=>$this->wilayah($l->taxData),'tahun'=>$l->tahun,'status'=>'LUNAS',
   'tanggal_bayar'=>$l->tanggal_bayar?->format('Y-m-d'),
   'waktu'=>$l->created_at?->toIso8601String(),
   'nominal'=>$cfg->show_nominal_pajak ? (float)$l->amount_after : null,
  ])->values()]);
 }

 public function publicRegionUnpaid(Request $r) {
  if ($res=$this->rateLimited('parity-region-unpaid:'.$r->ip(),30)) return $res;
  // Wajib menyebut wilayah: endpoint ini bukan untuk mengunduh semua penunggak.
  if (!$r->filled('dusun') && !$r->filled('rt') && !$r->filled('rw'))
   return response()->json(['success'=>false,'error'=>'Sebutkan dusun, RT, atau RW.'],422);
  $cfg=VillageConfig::current();
  $tahun=(int)$r->integer('tahun',$cfg->tahun_pajak);
  $limit=min(100,max(1,(int)$r->integer('limit',50)));
  $q=TaxData::where('tahun',$tahun)->where('payment_status','BELUM_LUNAS')
   ->when($r->filled('dusun'),fn($x)=>$x->where('dusun',$r->query('dusun')))
   ->when($r->filled('rt'),fn($x)=>$x->where('rt',$r->query('rt')))
   ->when($r->filled('rw'),fn($x)=>$x->where('rw',$r->query('rw')));
  $total=(clone $q)->count();
  $totalSisa=$cfg->show_nominal_pajak ? (float)(clone $q)->sum('sisa_tagihan') : null;
  $rows=$q->orderBy('nama_wp')->limit($limit)->get();
  return response()->json(['success'=>true,'tahun'=>$tahun,'total'=>$total,
   'totalSisa'=>$totalSisa,
   'data'=>$rows->map(fn($t)=>[
    'nama'=>$this->maskName($t->nama_wp),'nop'=>$this->maskNop($t->nop),
    'wilayah'=>$this->wilayah($t),'dusun'=>$t->dusun,'rt'=>$t->rt,'rw'=>$t->rw,
    'status'=>$t->payment_status,
    'sisa'=>$cfg->show_nominal_pajak ? (float)$t->sisa_tagihan : null,
   ])->values()]);
 }

 // --- Mobile petugas: auth token sama seperti Api\MobileController ---
 private function mobileUser(Request $r): ?User {
  $token=$r->bearerToken() ?: $r->header('x-mobile-token');
  if (!$token) return null;
  $row=MobileToken::where('token_hash',hash('sha256',$token))
   ->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',now()))->first();
  if (!$row) return null;
  $row->update(['last_used_at'=>now()]);
  $u=$row->user;
  return ($u && in_array($u->role,['ADMIN','PENARIK'],true) && !$u->must_change_password) ? $u : null;
 }
 private function mobileUnauth() { return response()->json(['success'=>false,'error'=>'Tidak terautentikasi.'],401); }

 public function mobileNotifications(Request $r) {
  $u=$this->mobileUser($r); if (!$u) return $this->mobileUnauth();
  $page=max(1,(int)$r->integer('page',1)); $limit=min(100,max(1,(int)$r->integer('limit',20)));
  $q=AppNotification::where('user_id',$u->id)->latest();
  $total=$q->count(); $rows=$q->forPage($page,$limit)->get();
  return response()->json(['success'=>true,
   'data'=>$rows->map(fn($n)=>['id'=>$n->id,'title'=>$n->title,'body'=>$n->body,'url'=>$n->url,
    'readAt'=>$n->read_at?->toIso8601String(),'createdAt'=>$n->created_at?->toIso8601String()])->values(),
   'unreadCount'=>AppNotification::unreadCount($u->id),'hasMore'=>($page*$limit)<$total]);
 }
 public function mobileNotificationRead(Request $r,int $id) {
  $u=$this->mobileUser($r); if (!$u) return $this->mobileUnauth();
  // Milik orang lain = tidak ditemukan (tidak membocorkan keberadaan notifikasi).
  $n=AppNotification::where('user_id',$u->id)->find($id);
  if (!$n) return response()->json(['success'=>false,'error'=>'Notifikasi tidak ditemukan.'],404);
  if (!$n->read_at) $n->update(['read_at'=>now()]);
  return response()->json(['success'=>true,'data'=>['id'=>$n->id,
   'readAt'=>$n->read_at?->toIso8601String()],
   'unreadCount'=>AppNotification::unreadCount($u->id)]);
 }
 public function mobileNotificationsReadAll(Request $r) {
  $u=$this->mobileUser($r); if (!$u) return $this->mobileUnauth();
  $n=AppNotification::where('user_id',$u->id)->unread()->update(['read_at'=>now()]);
  return response()->json(['success'=>true,'updated'=>$n,'unreadCount'=>0]);
 }
 public function mobilePushRegister(Request $r) {
  $u=$this->mobileUser($r); if (!$u) return $this->mobileUnauth();
  $d=$r->validate(['token'=>'required|string|max:255',
   'platform'=>'nullable|in:ios,android','deviceName'=>'nullable|string|max:100',
   'device_name'=>'nullable|string|max:100']);
  if (!preg_match('/^(ExponentPushToken|ExpoPushToken)\[[A-Za-z0-9_-]+\]$/',$d['token']))
   return response()->json(['success'=>false,'error'=>'Format token push Expo tidak valid.'],422);
  $row=ExpoPushToken::updateOrCreate(['token'=>$d['token']],[
   'user_id'=>$u->id,'platform'=>$d['platform']??null,
   'device_name'=>$d['deviceName']??$d['device_name']??null,'last_seen_at'=>now()]);
  return response()->json(['success'=>true,'data'=>['id'=>$row->id,'platform'=>$row->platform]]);
 }
 public function mobilePushUnregister(Request $r) {
  $u=$this->mobileUser($r); if (!$u) return $this->mobileUnauth();
  $d=$r->validate(['token'=>'required|string|max:255']);
  $n=ExpoPushToken::where('user_id',$u->id)->where('token',$d['token'])->delete();
  return response()->json(['success'=>true,'deleted'=>$n]);
 }

 // --- Mobile publik: buka sensor satu WP dengan PIN NOP ---
 public function mobilePublicUnmask(Request $r) {
  $d=$r->validate(['nop'=>'required|string|max:30','pin'=>'required|digits:4',
   'tahun'=>'nullable|integer|min:2000|max:2100']);
  $digits=preg_replace('/\D/','',$d['nop']);
  // Batas ketat per IP+NOP: PIN hanya 4 digit turunan NOP (paritas Portal/Next).
  if ($res=$this->rateLimited('parity-unmask:'.$r->ip().':'.hash('sha256',$digits),5)) return $res;
  $tax=TaxData::with('penarik:id,name,phone_number,dusun,rt,rw')
   ->whereRaw("replace(replace(nop,'.',''),'-','') = ?",[$digits])
   ->when(!empty($d['tahun']),fn($q)=>$q->where('tahun',$d['tahun']))
   ->orderByDesc('tahun')->first();
  $valid=$tax ? [substr($digits,13,4),substr($digits,-4)] : [];
  $ok=$tax && collect($valid)->contains(fn($v)=>$v!=='' && hash_equals($v,$d['pin']));
  AuditLog::record('PUBLIC_UNMASK','TaxData',$this->maskNop($digits),
   $ok?'PIN benar':'PIN salah/NOP tidak ditemukan');
  if (!$ok)
   return response()->json(['success'=>false,'error'=>'NOP atau PIN tidak valid.'],422);
  return response()->json(['success'=>true,'data'=>[
   'id'=>$tax->id,'nop'=>$tax->nop,'namaWp'=>$tax->nama_wp,'alamatObjek'=>$tax->alamat_objek,
   'luasTanah'=>$tax->luas_tanah,'luasBangunan'=>$tax->luas_bangunan,
   'ketetapan'=>(float)$tax->ketetapan,'pembayaran'=>(float)$tax->pembayaran,
   'sisaTagihan'=>(float)$tax->sisa_tagihan,'tanggalBayar'=>$tax->tanggal_bayar?->format('Y-m-d'),
   'tempatBayar'=>$tax->tempat_bayar,'tahun'=>$tax->tahun,
   'dusun'=>$tax->dusun,'rt'=>$tax->rt,'rw'=>$tax->rw,'paymentStatus'=>$tax->payment_status,
   'penarik'=>$tax->penarik?['name'=>$tax->penarik->name,'phoneNumber'=>$tax->penarik->phone_number,
    'dusun'=>$tax->penarik->dusun,'rt'=>$tax->penarik->rt,'rw'=>$tax->penarik->rw]:null,
  ]]);
 }

 // --- Admin: hapus massal dengan konfirmasi string persis ---
 private function confirmFail(Request $r,string $expected) {
  $msg='Konfirmasi harus persis: '.$expected;
  return $r->expectsJson()
   ? response()->json(['success'=>false,'error'=>$msg],422)
   : back()->withErrors(['konfirmasi'=>$msg])->withInput();
 }
 private function bulkDone(Request $r,string $msg,array $data) {
  return $r->expectsJson()
   ? response()->json(['success'=>true,'message'=>$msg,'data'=>$data])
   : back()->with('success',$msg);
 }
 /** Hapus semua data pajak satu tahun. Ledger tetap tersimpan (tax_data_id null). */
 public function bulkDeleteTaxByYear(Request $r) {
  $admin=$this->requireAdmin($r);
  $d=$r->validate(['tahun'=>'required|integer|min:2000|max:2100','konfirmasi'=>'required|string']);
  if (trim($d['konfirmasi'])!=='HAPUS '.$d['tahun'])
   return $this->confirmFail($r,'HAPUS '.$d['tahun']);
  $deleted=DB::transaction(fn()=>TaxData::where('tahun',$d['tahun'])->delete());
  AuditLog::record('TAX_BULK_DELETE_YEAR','TaxData',(string)$d['tahun'],
   "$deleted data pajak tahun {$d['tahun']} dihapus massal",$admin->id);
  return $this->bulkDone($r,"$deleted data pajak tahun {$d['tahun']} dihapus. Riwayat ledger tetap tersimpan.",
   ['tahun'=>(int)$d['tahun'],'deleted'=>$deleted]);
 }
 /** Kosongkan arsip (semua, atau satu tahun bila tahun diisi): baris + file di disk local. */
 public function archiveClear(Request $r) {
  $admin=$this->requireAdmin($r);
  $d=$r->validate(['tahun'=>'nullable|integer|min:2000|max:2100','konfirmasi'=>'required|string']);
  $expected='HAPUS ARSIP'.(!empty($d['tahun'])?' '.$d['tahun']:'');
  if (trim($d['konfirmasi'])!==$expected) return $this->confirmFail($r,$expected);
  $rows=0; $files=0;
  ArchiveFile::when(!empty($d['tahun']),fn($q)=>$q->where('tahun',$d['tahun']))
   ->orderBy('id')->chunkById(500,function($chunk) use(&$rows,&$files){
    foreach($chunk as $a){
     // Hanya file arsip sendiri yang dihapus dari disk; baris tetap dihapus.
     if (is_string($a->path) && str_starts_with($a->path,'arsip/') && !str_contains($a->path,'..')
         && Storage::disk('local')->exists($a->path)){
      Storage::disk('local')->delete($a->path); $files++;
     }
    }
    $rows+=ArchiveFile::whereIn('id',$chunk->pluck('id'))->delete();
   });
  AuditLog::record('ARCHIVE_CLEAR','ArchiveFile',!empty($d['tahun'])?(string)$d['tahun']:null,
   "$rows baris arsip dihapus ($files file)",$admin->id);
  return $this->bulkDone($r,"Arsip dikosongkan: $rows baris, $files file dihapus.",
   ['tahun'=>$d['tahun']??null,'deleted'=>$rows,'filesDeleted'=>$files]);
 }
}
