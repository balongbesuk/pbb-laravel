<?php
namespace App\Http\Controllers;
use App\Models\{PaymentLedger,TaxData,User};
use App\Models\VillageConfig;
use App\Services\Turnstile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
class PortalController extends Controller {
 public function index() {
  if (!User::exists()) return redirect()->route('install');
  $cfg=VillageConfig::current();
  $mask=function($n){$a=preg_split('/\s+/',trim((string)$n));return ($a[0]??'').(count($a)>1?' '.implode(' ',array_map(fn($x)=>mb_substr($x,0,1).'.',array_slice($a,1))):'');};
  $terakhir=PaymentLedger::where('tahun',$cfg->tahun_pajak)->where('to_status','LUNAS')->latest()->limit(5)->get()
   ->map(fn($l)=>['nama'=>$mask($l->nama_wp),'tanggal'=>$l->tanggal_bayar?->format('Y-m-d')??$l->created_at?->format('Y-m-d'),'nominal'=>$cfg->show_nominal_pajak?max(0,(float)$l->amount_after-(float)$l->amount_before):null]);
  $belum=TaxData::where('tahun',$cfg->tahun_pajak)->where('payment_status','BELUM_LUNAS')
   ->selectRaw("coalesce(dusun,'-') wilayah,count(*) jumlah_objek,sum(sisa_tagihan) total_tagihan")->groupBy('dusun')->orderByDesc('jumlah_objek')->limit(10)->get()
   ->map(fn($x)=>['wilayah'=>$x->wilayah,'jumlah_objek'=>(int)$x->jumlah_objek,'total_tagihan'=>$cfg->show_nominal_pajak?(float)$x->total_tagihan:null]);
  return Inertia::render('Portal',['siteKey'=>config('services.turnstile.site_key'),'turnstileEnabled'=>(new Turnstile)->enabled(),'results'=>session('results'),'message'=>session('message'),'publicMapEnabled'=>(bool)$cfg->enable_public_gis,'pembayaranTerakhir'=>$terakhir,'belumBayarPerWilayah'=>$belum,'epay_url'=>$cfg->epay_url??null]);
 }

 // Peta publik halaman depan (seperti Next): hanya bila saklar admin aktif.
 // Properti GeoJSON asli dibuang semua; yang keluar hanya nama tersensor,
 // NOP tersensor, blok/wilayah, status, dan nominal bila pengaturan mengizinkan.
 public function publicMap() {
  $cfg=VillageConfig::current();
  abort_unless($cfg->enable_public_gis,404);
  $path=Storage::disk('local')->path('pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/storage-maps/wp.json');
  if (!is_file($path)) return response()->json(['type'=>'FeatureCollection','features'=>[]]);
  $geo=json_decode(file_get_contents($path),true);
  if (!is_array($geo) || !is_array($geo['features']??null))
   return response()->json(['type'=>'FeatureCollection','features'=>[]]);
  $tax=TaxData::where('tahun',$cfg->tahun_pajak)->get()
   ->keyBy(fn($t)=>preg_replace('/\D/','',$t->nop));
  $features=[];
  foreach($geo['features'] as $feature){
   if (!is_array($feature) || !isset($feature['geometry'])) continue;
   $p=is_array($feature['properties']??null)?$feature['properties']:[];
   $nop=preg_replace('/\D/','',(string)($p['fullNop']??$p['nop']??''));
   $t=$tax[$nop]??null;
   $features[]=['type'=>'Feature','geometry'=>$feature['geometry'],'properties'=>[
    'nama'=>$this->maskName((string)($t?->nama_wp ?? $p['name'] ?? $p['nama_wp'] ?? 'Bidang')),
    'nop'=>$nop?$this->maskNop($nop):null,
    'blok'=>isset($p['blok'])?(string)$p['blok']:null,
    // Layer wilayah untuk toggle/filter peta (bukan data pribadi).
    'desa'=>$cfg->nama_desa ?: null,'dusun'=>$t?->dusun,'rw'=>$t?->rw,'rt'=>$t?->rt,
    'wilayah'=>$t?trim(($t->dusun?"Dusun {$t->dusun}":'').($t->rt?" RT {$t->rt}":'').($t->rw?" RW {$t->rw}":'')) ?: null:null,
    'payment_status'=>$t?->payment_status,
    'nominal'=>$cfg->show_nominal_pajak && $t ? $t->sisa_tagihan : null,
   ]];
  }
  return response()->json(['type'=>'FeatureCollection','features'=>$features],200,
   ['Content-Type'=>'application/geo+json','Cache-Control'=>'no-store']);
 }
 public function search(Request $request, Turnstile $turnstile) {
  $data=$request->validate(['q'=>'required|string|max:30','cf-turnstile-response'=>'nullable|string']);
  if (!$turnstile->verify($data['cf-turnstile-response']??null,$request->ip()))
   return back()->with('message','Verifikasi Turnstile diperlukan.')->withInput();
  $cfg=VillageConfig::current(); $q=trim($data['q']); $digits=preg_replace('/\D/','',$q);
  $rows=TaxData::with('penarik:id,name,phone_number,dusun,rt,rw')->where('tahun',$cfg->tahun_pajak)
   ->where(function($x) use($q,$digits){ $x->where('nama_wp','like',"%$q%"); if(strlen($digits)>=6) $x->orWhereRaw("replace(replace(nop,'.',''),'-','') like ?",["%$digits%"]); })
   ->orderBy('nama_wp')->limit(20)->get();
  $results=$rows->map(fn($t)=>[
   'id'=>$t->id,'tahun'=>$t->tahun,'nop'=>$this->maskNop($t->nop),'nama_wp'=>$this->maskName($t->nama_wp),
   'alamat'=>trim(($t->dusun?"Dusun {$t->dusun}":'').($t->rt?" RT {$t->rt}":'').($t->rw?" RW {$t->rw}":'')) ?: '-',
   'luas_tanah'=>$t->luas_tanah,'luas_bangunan'=>$t->luas_bangunan,'status'=>$t->payment_status,
   'tagihan'=>$cfg->show_nominal_pajak ? $t->sisa_tagihan : null,'tanggal_bayar'=>$t->tanggal_bayar?->format('Y-m-d'),
   'updated_at'=>$t->updated_at?->format('Y-m-d H:i'),
   'petugas'=>$t->penarik?['nama'=>$t->penarik->name,'wilayah'=>trim("{$t->penarik->dusun} RT {$t->penarik->rt} RW {$t->penarik->rw}")]:null,
  ])->all();
  return back()->with('results',$results)->with('message',$results?null:'Data tidak ditemukan.')->withInput();
 }
 public function pin(Request $request) {
  $data=$request->validate(['id'=>'required|integer','pin'=>'required|digits:4','tujuan'=>'nullable|in:kwitansi,esppt,mutasi,spop']);
  $tax=TaxData::findOrFail($data['id']);
  $digits=preg_replace('/\D/','',$tax->nop);
  $valid=[substr($digits,13,4),substr($digits,-4)]; // nomor urut NOP (sebelum digit akhir) atau 4 digit absolut terakhir, sama seperti versi Next.js
  if (!collect($valid)->contains(fn($v)=>hash_equals($v,$data['pin']))) return back()->withErrors(['pin'=>'PIN Salah.']);
  $request->session()->put('pin_verified.'.$tax->id,true);
  return match($data['tujuan']??'kwitansi') {
   'esppt'=>redirect()->route('esppt.download',$tax),
   'mutasi'=>redirect('/pengajuan?type=MUTASI&tax_id='.$tax->id),
   'spop'=>redirect('/spop?tax_id='.$tax->id),
   default=>redirect()->route('receipt',$tax),
  };
 }
 private function maskNop(string $nop): string { $d=preg_replace('/\D/','',$nop); return strlen($d)>=4 ? substr($d,0,2).'.'.substr($d,2,2).'.XXX.XXX-XXXX.X' : 'XXX'; }
 private function maskName(string $name): string { $p=preg_split('/\s+/',$name); return $p[0].(count($p)>1?' '.implode(' ',array_map(fn($x)=>mb_substr($x,0,1).'.',array_slice($p,1))):''); }
}
