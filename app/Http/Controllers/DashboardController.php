<?php
namespace App\Http\Controllers;
use App\Models\PaymentLedger;
use App\Models\TaxData;
use App\Models\VillageConfig;
use Illuminate\Http\Request;
use Inertia\Inertia;
class DashboardController extends Controller {
 public function __invoke(Request $request) {
  $tahun=(int)$request->integer('tahun',VillageConfig::current()->tahun_pajak);
  $base=TaxData::visibleTo($request->user())->where('tahun',$tahun);
  $stats=['total'=>(clone $base)->count(),'lunas'=>(clone $base)->where('payment_status','LUNAS')->count(),
   'belum'=>(clone $base)->where('payment_status','BELUM_LUNAS')->count(),
   'target'=>(float)(clone $base)->sum('ketetapan'),'terbayar'=>(float)(clone $base)->sum('pembayaran'),
   'sisa'=>(float)(clone $base)->sum('sisa_tagihan')];
  $stats['persen']=$stats['total']?round($stats['lunas']/$stats['total']*100,1):0;
  $perDusun=(clone $base)->selectRaw("coalesce(dusun,'-') dusun,count(*) total,sum(case when payment_status='LUNAS' then 1 else 0 end) lunas,sum(sisa_tagihan) sisa")
   ->groupBy('dusun')->orderBy('dusun')->get();
  $ledger=PaymentLedger::with('actor:id,name')->when($request->user()->role==='PENARIK',fn($q)=>$q->where('actor_id',$request->user()->id))
   ->latest()->limit(10)->get();
  return Inertia::render('Dashboard',['stats'=>$stats,'perDusun'=>$perDusun,'ledger'=>$ledger,'tahun'=>$tahun]);
 }
}
