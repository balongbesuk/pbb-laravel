<?php
namespace App\Http\Controllers;
use App\Models\TaxData;
use App\Models\User;
use App\Models\VillageConfig;
use App\Services\PaymentService;
use App\Services\XlsxReader;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
class TaxDataController extends Controller {
 public function index(Request $request) {
  $tahun=(int)$request->integer('tahun',VillageConfig::current()->tahun_pajak);
  $rows=TaxData::visibleTo($request->user())->with('penarik:id,name')->where('tahun',$tahun)
   ->when($request->q,fn($q,$v)=>$q->where(fn($x)=>$x->where('nama_wp','like',"%$v%")->orWhere('nop','like',"%$v%")->orWhere('alamat_objek','like',"%$v%")))
   ->when($request->status,fn($q,$v)=>$q->where('payment_status',$v))
   ->when($request->dusun,fn($q,$v)=>$q->where('dusun',$v))
   ->orderByRaw("case payment_status when 'BELUM_LUNAS' then 0 when 'LUNAS' then 1 else 2 end")->orderBy('nama_wp')
   ->paginate(25)->withQueryString();
  return Inertia::render('Tax/Index',['rows'=>$rows,'filters'=>$request->only(['q','status','dusun']),'tahun'=>$tahun,
   'dusunList'=>TaxData::where('tahun',$tahun)->whereNotNull('dusun')->distinct()->orderBy('dusun')->pluck('dusun'),
   'penarikList'=>User::whereIn('role',['ADMIN','PENARIK'])->orderBy('name')->get(['id','name','role'])]);
 }
 public function store(Request $request) { $t=TaxData::create($this->validated($request)); return back()->with('success','Data pajak ditambahkan.'); }
 public function update(Request $request, TaxData $tax) { $tax->update($this->validated($request,$tax)); return back()->with('success','Data pajak diperbarui.'); }
 public function destroy(TaxData $tax) { $tax->delete(); return back()->with('success','Data pajak dihapus. Riwayat ledger tetap tersimpan.'); }
 public function show(Request $request, TaxData $tax) {
  abort_if($request->user()->role==='PENARIK' && $tax->penarik_id!==$request->user()->id,403);
  return Inertia::render('Tax/Show',['tax'=>$tax->load('penarik:id,name'),'ledger'=>$tax->ledger()->with('actor:id,name')->get()]);
 }
 public function payment(Request $request, TaxData $tax, PaymentService $svc) {
  abort_if($request->user()->role==='PENARIK' && $tax->penarik_id!==$request->user()->id,403);
  $data=$request->validate(['payment_status'=>'required|in:LUNAS,BELUM_LUNAS,TIDAK_TERBIT,SUSPEND','pembayaran'=>'nullable|numeric|min:0','tanggal_bayar'=>'nullable|date','tempat_bayar'=>'nullable|string|max:100']);
  $svc->update($tax,$data,$request->user());
  return back()->with('success','Pembayaran diperbarui dan tercatat di ledger.');
 }
 public function bulkLunas(Request $request, PaymentService $svc) {
  $data=$request->validate(['ids'=>'required|array|min:1','ids.*'=>'integer']);
  $rows=TaxData::visibleTo($request->user())->whereIn('id',$data['ids'])->get();
  foreach($rows as $t) if($t->payment_status!=='LUNAS') $svc->update($t,['payment_status'=>'LUNAS','tempat_bayar'=>'Bulk'],$request->user(),'BULK');
  return back()->with('success',count($rows).' data diproses lunas.');
 }
 public function export(Request $request) {
  $rows=TaxData::visibleTo($request->user())->orderBy('tahun')->orderBy('nama_wp')->get();
  return response()->streamDownload(function() use($rows){
   $o=fopen('php://output','w'); fputcsv($o,['nop','nama_wp','alamat_objek','luas_tanah','luas_bangunan','ketetapan','denda','pembayaran','sisa_tagihan','tanggal_bayar','tempat_bayar','tahun','dusun','rt','rw','payment_status'],';');
   foreach($rows as $t) fputcsv($o,array_map(fn($v)=>is_string($v)&&preg_match('/^[=+\-@\t\r]/',$v)?"'".$v:$v,[$t->nop,$t->nama_wp,$t->alamat_objek,$t->luas_tanah,$t->luas_bangunan,$t->ketetapan,$t->denda,$t->pembayaran,$t->sisa_tagihan,$t->tanggal_bayar?->format('Y-m-d'),$t->tempat_bayar,$t->tahun,$t->dusun,$t->rt,$t->rw,$t->payment_status]),';');
   fclose($o);
  },'data-pajak.csv',['Content-Type'=>'text/csv']);
 }
 public function import(Request $request, PaymentService $svc) {
  $request->validate(['file'=>'required|file|max:10240']);
  $file=$request->file('file'); $ext=strtolower($file->getClientOriginalExtension());
  if ($ext==='xls') return back()->with('error','File .xls lama tidak didukung, simpan sebagai .xlsx atau .csv.');
  if ($ext==='xlsx') { try { $rows=XlsxReader::rows($file->getRealPath()); } catch (\Throwable $e) { return back()->with('error',$e->getMessage()); } }
  else {
   $h=fopen($file->getRealPath(),'r'); $first=fgets($h); rewind($h);
   $delim=str_contains($first??'',';')?';':','; $rows=[];
   while(($r=fgetcsv($h,0,$delim))!==false) $rows[]=$r; fclose($h);
  }
  if (!$rows) return back()->with('error','File kosong.');
  $head=array_map(fn($x)=>strtolower(trim((string)$x)),array_shift($rows)); $n=0;
  foreach($rows as $row){
   if(count($row)<count($head)) $row=array_pad($row,count($head),'');
   $d=array_combine($head,array_slice($row,0,count($head)));
   if(empty($d['nop'])||empty($d['nama_wp'])) continue;
   $tahun=(int)($d['tahun']??VillageConfig::current()->tahun_pajak);
   $num=fn($k)=>(float)str_replace(',','.',str_replace('.','',(string)($d[$k]??0))) ?: (float)($d[$k]??0);
   $existing=TaxData::where('nop',$d['nop'])->where('tahun',$tahun)->first();
   $vals=['nama_wp'=>$d['nama_wp'],'alamat_objek'=>$d['alamat_objek']??'','luas_tanah'=>$num('luas_tanah'),'luas_bangunan'=>$num('luas_bangunan'),
    'ketetapan'=>$num('ketetapan'),'denda'=>$num('denda'),'dusun'=>$d['dusun']??null,'rt'=>$d['rt']??null,'rw'=>$d['rw']??null];
   if($existing && $existing->payment_status==='LUNAS'){ $existing->update($vals); $n++; continue; }
   $tax=TaxData::updateOrCreate(['nop'=>$d['nop'],'tahun'=>$tahun],$vals);
   $status=strtoupper($d['payment_status']??'BELUM_LUNAS');
   if(in_array($status,['LUNAS','BELUM_LUNAS','TIDAK_TERBIT','SUSPEND'],true))
    $svc->update($tax,['payment_status'=>$status,'pembayaran'=>isset($d['pembayaran'])&&$d['pembayaran']!==''?$num('pembayaran'):null,'tanggal_bayar'=>$d['tanggal_bayar']??null,'tempat_bayar'=>$d['tempat_bayar']??'Impor'],$request->user(),'IMPORT');
   $n++;
  }
  AuditLog::record('IMPORT_TAX','TaxData',null,"$n baris diimpor ($ext)",$request->user()->id);
  return back()->with('success',"$n baris diimpor.");
 }
 private function validated(Request $request, ?TaxData $tax=null): array {
  $d=$request->validate(['nop'=>'required|string|max:30','nama_wp'=>'required|string|max:150','alamat_objek'=>'required|string|max:255',
   'luas_tanah'=>'nullable|numeric|min:0','luas_bangunan'=>'nullable|numeric|min:0','ketetapan'=>'nullable|numeric|min:0','denda'=>'nullable|numeric|min:0',
   'tahun'=>'required|integer|min:2000|max:2100','dusun'=>'nullable|string|max:100','rt'=>'nullable|string|max:10','rw'=>'nullable|string|max:10',
   'penarik_id'=>'nullable|exists:users,id']);
  foreach(['luas_tanah','luas_bangunan','ketetapan','denda'] as $k) $d[$k]=(float)($d[$k]??0);
  if(!$tax){ $d['sisa_tagihan']=$d['ketetapan']+$d['denda']; }
  return $d;
 }
}
