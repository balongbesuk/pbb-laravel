<?php
namespace App\Http\Controllers;
use App\Models\{AppNotification,AuditLog,TaxData,User,VillageConfig};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
/** Penugasan wilayah bulk/by-filter (ADMIN): tugaskan penarik berdasarkan
 *  dusun/RT/RW/tahun/status, atau pilihan ID dari pratinjau. */
class AssignmentController extends Controller {
 private function criteria(Request $r): array {
  $d=$r->validate(['tahun'=>'nullable|integer|min:2000|max:2100','dusun'=>'nullable|string|max:100',
   'rt'=>'nullable|string|max:10','rw'=>'nullable|string|max:10',
   'status'=>'nullable|in:BELUM_LUNAS,LUNAS,TIDAK_TERBIT,SUSPEND']);
  $d['tahun']=(int)($d['tahun']??VillageConfig::current()->tahun_pajak);
  foreach (['dusun','rt','rw','status'] as $k) $d[$k]=($d[$k]??null)?:null;
  return $d;
 }
 private function query(array $c) {
  return TaxData::where('tahun',$c['tahun'])
   ->when($c['dusun'],fn($q,$v)=>$q->where('dusun',$v))
   ->when($c['rt'],fn($q,$v)=>$q->where('rt',$v))
   ->when($c['rw'],fn($q,$v)=>$q->where('rw',$v))
   ->when($c['status'],fn($q,$v)=>$q->where('payment_status',$v));
 }
 public function index(Request $r) {
  $c=$this->criteria($r);
  $preview=null;
  if ($r->boolean('preview')) {
   $q=$this->query($c);
   $preview=['count'=>(clone $q)->count(),
    'rows'=>$q->with('penarik:id,name')->orderBy('nama_wp')->limit(100)
     ->get(['id','nop','nama_wp','dusun','rt','rw','payment_status','penarik_id'])];
  }
  $distinct=fn($col)=>TaxData::where('tahun',$c['tahun'])->whereNotNull($col)->where($col,'!=','')
   ->distinct()->orderBy($col)->pluck($col);
  return Inertia::render('Assignment',['filters'=>$c,'preview'=>$preview,
   'dusunList'=>$distinct('dusun'),'rtList'=>$distinct('rt'),'rwList'=>$distinct('rw'),
   'penarikList'=>User::whereIn('role',['ADMIN','PENARIK'])->orderBy('name')->get(['id','name','role','dusun','rt','rw'])]);
 }
 public function store(Request $r) {
  $d=$r->validate(['penarik_id'=>'nullable|exists:users,id',
   'ids'=>'nullable|array|max:5000','ids.*'=>'integer']);
  $target=($d['penarik_id']??null) ? User::findOrFail($d['penarik_id']) : null;
  abort_if($target && !in_array($target->role,['ADMIN','PENARIK'],true),422,'Penarik harus ADMIN atau PENARIK.');
  $ids=array_values(array_unique(array_map('intval',$d['ids']??[])));
  if ($ids) { $q=TaxData::whereIn('id',$ids); $label='pilihan ID ('.count($ids).')'; $criteria=['ids'=>$ids]; }
  else { $criteria=$this->criteria($r); $q=$this->query($criteria); $label='filter '.json_encode($criteria); }
  $count=DB::transaction(fn()=> (clone $q)->update(['penarik_id'=>$target?->id,'updated_at'=>now()]));
  AuditLog::record('ASSIGN_REGION','TaxData',$target?->name??'(dilepas)',
   "$count data ditugaskan ke ".($target?->name??'tanpa penarik')." via $label",$r->user()->id);
  if ($target && $target->id!==$r->user()->id)
   AppNotification::notify([$target->id],'Penugasan wilayah baru',
    "$count data pajak ditugaskan kepada Anda ($label).",'/data-pajak');
  return back()->with('success',"$count data pajak ".($target?"ditugaskan ke {$target->name}.":'dilepas dari penarik.'));
 }
}
