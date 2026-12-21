<?php
namespace App\Http\Controllers;
use App\Models\AuditLog;
use App\Models\TaxData;
use App\Models\VillageConfig;
use App\Services\SimplePdf;
use App\Services\XlsxWriter;
use Illuminate\Http\Request;
use Inertia\Inertia;
class ReportController extends Controller {
 private function query(Request $r) {
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  return TaxData::visibleTo($r->user())->with('penarik:id,name')->where('tahun',$tahun)
   ->when($r->status,fn($q,$v)=>$q->where('payment_status',$v))
   ->when($r->dusun,fn($q,$v)=>$q->where('dusun',$v))
   ->orderBy('dusun')->orderBy('nama_wp');
 }
 private function summary($rows): array {
  return ['total'=>$rows->count(),
   'lunas'=>$rows->where('payment_status','LUNAS')->count(),
   'belum'=>$rows->where('payment_status','BELUM_LUNAS')->count(),
   'target'=>(float)$rows->sum('ketetapan'),'terbayar'=>(float)$rows->sum('pembayaran'),
   'sisa'=>(float)$rows->sum('sisa_tagihan')];
 }
 public function index(Request $r) {
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  $rows=$this->query($r)->get();
  return Inertia::render('Report',['summary'=>$this->summary($rows),'tahun'=>$tahun,
   'filters'=>$r->only(['status','dusun']),
   'dusunList'=>TaxData::where('tahun',$tahun)->whereNotNull('dusun')->distinct()->orderBy('dusun')->pluck('dusun'),
   'perDusun'=>$rows->groupBy(fn($t)=>$t->dusun?:'-')->map(fn($g,$d)=>['dusun'=>$d]+$this->summary($g))->values()]);
 }
 private function tableRows(Request $r): array {
  $rows=$this->query($r)->get(); $s=$this->summary($rows);
  $out=[['NOP','Nama WP','Alamat Objek','Dusun','RT/RW','Ketetapan','Denda','Dibayar','Sisa','Status','Tgl Bayar','Petugas']];
  foreach($rows as $t) $out[]=[$t->nop,$t->nama_wp,$t->alamat_objek,$t->dusun??'-',
   trim(($t->rt??'').'/'.($t->rw??''),'/'),(float)$t->ketetapan,(float)$t->denda,(float)$t->pembayaran,
   (float)$t->sisa_tagihan,$t->payment_status,$t->tanggal_bayar?->format('Y-m-d')??'', $t->penarik?->name??''];
  $out[]=['TOTAL '.$s['total'].' WP ('.$s['lunas'].' lunas)','','','','',$s['target'],'',$s['terbayar'],$s['sisa'],'','',''];
  return [$out,$s];
 }
 public function xlsx(Request $r) {
  [$rows]= $this->tableRows($r);
  AuditLog::record('REPORT_XLSX','TaxData',null,count($rows)-2 .' baris',$r->user()->id);
  return response(XlsxWriter::make($rows,[24,24,30,14,9,14,12,14,14,14,12,18]),200,[
   'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
   'Content-Disposition'=>'attachment; filename="laporan-pbb-'.$r->integer('tahun',VillageConfig::current()->tahun_pajak).'.xlsx"']);
 }
 public function pdf(Request $r) {
  [$rows,$s]=$this->tableRows($r);
  $cfg=VillageConfig::current();
  $rp=fn($n)=>'Rp'.number_format((float)$n,0,',','.');
  $body=array_slice($rows,1);
  foreach($body as &$row){ foreach([5,6,7,8] as $i) if(is_numeric($row[$i])) $row[$i]=$rp($row[$i]); }
  AuditLog::record('REPORT_PDF','TaxData',null,count($body).' baris',$r->user()->id);
  $pdf=SimplePdf::table('Laporan PBB Desa '.$cfg->nama_desa.' Tahun '.$r->integer('tahun',$cfg->tahun_pajak)
   .' — '.$s['total'].' WP, '.$s['lunas'].' lunas, sisa '.$rp($s['sisa']),
   $rows[0],$body,[95,90,110,55,35,62,45,62,62,58,55,70],true);
  return response($pdf,200,['Content-Type'=>'application/pdf',
   'Content-Disposition'=>'attachment; filename="laporan-pbb-'.$r->integer('tahun',$cfg->tahun_pajak).'.pdf"']);
 }
}
