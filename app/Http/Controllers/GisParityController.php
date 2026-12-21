<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,TaxData,VillageConfig};
use App\Services\{SimplePdf,XlsxWriter};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
class GisParityController extends Controller {
 private function mapPath(): ?string { foreach([Storage::disk('local')->path('pbb-next/maps/wp.json'),storage_path('app/pbb-next/maps/wp.json'),storage_path('app/pbb-next/storage-maps/wp.json')] as $p) if(is_file($p)) return $p; return null; }
 private function geo(): array { $p=$this->mapPath(); $g=$p?json_decode(file_get_contents($p),true):null; return is_array($g)&&isset($g['features'])?$g:['type'=>'FeatureCollection','features'=>[]]; }
 private function stats(Request $r): array { $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak); $base=TaxData::visibleTo($r->user())->where('tahun',$tahun);
  $mapped=[]; foreach($this->geo()['features'] as $f){$n=preg_replace('/\D/','',(string)($f['properties']['fullNop']??$f['properties']['nop']??'')); if($n)$mapped[$n]=1;}
  // Blok bukan kolom tax_data: turunkan dari 3 digit segmen NOP sebelum '-',
  // sama seperti regionStats() dan regionUnpaid().
  $blokSql="case when instr(nop,'-')>3 then substr(nop,instr(nop,'-')-3,3) else null end";
  $blokDariNop=function($nop){$p=strpos((string)$nop,'-'); return $p!==false&&$p>=3?substr((string)$nop,$p-3,3):'-';};
  $labelDari=function($t,$col) use($blokDariNop){$v=$col==='blok'?$blokDariNop($t->nop):trim((string)($t->$col??'')); return $v!==''?$v:'-';};
  $cnt=[]; foreach((clone $base)->get(['nop','dusun','rt','rw']) as $t){
   if(!isset($mapped[preg_replace('/\D/','',$t->nop)])) continue;
   foreach(['dusun','rt','rw','blok'] as $col){$k=$labelDari($t,$col);$cnt[$col][$k]=($cnt[$col][$k]??0)+1;}
  }
  $out=['tahun'=>$tahun];
  foreach(['dusun'=>'perDusun','rt'=>'perRt','rw'=>'perRw','blok'=>'perBlok'] as $col=>$key){
   $expr=$col==='blok'?$blokSql:$col;
   $rows=(clone $base)->selectRaw("coalesce(nullif(trim($expr),''),'-') label,count(*) total,sum(case when payment_status='LUNAS' then 1 else 0 end) lunas,sum(case when payment_status='BELUM_LUNAS' then 1 else 0 end) belum,sum(ketetapan) target,sum(pembayaran) terbayar,sum(sisa_tagihan) sisa")->groupBy('label')->orderBy('label')->get();
   $out[$key]=$rows->map(fn($x)=>[$col=>$x->label,'label'=>$x->label,'total'=>(int)$x->total,'lunas'=>(int)$x->lunas,'belum'=>(int)$x->belum,'target'=>(float)$x->target,'terbayar'=>(float)$x->terbayar,'sisa'=>(float)$x->sisa,'terpetakan'=>$cnt[$col][$x->label]??0])->values();
  } return $out; }
 public function report(Request $r){ abort_if($r->user()->role==='PENGGUNA',403); return Inertia::render('GisReport',$this->stats($r)); }
 public function reportExcel(Request $r){ abort_if($r->user()->role==='PENGGUNA',403); $s=$this->stats($r); $rows=[['Kelompok','Wilayah','Total','Lunas','Belum','Terpetakan','Target','Terbayar','Sisa']];
  foreach(['perDusun'=>'Dusun','perRt'=>'RT','perRw'=>'RW','perBlok'=>'Blok'] as $k=>$label) foreach($s[$k] as $x)$rows[]=[$label,$x['label'],$x['total'],$x['lunas'],$x['belum'],$x['terpetakan'],$x['target'],$x['terbayar'],$x['sisa']];
  return response(XlsxWriter::make($rows,[14,18,10,10,10,12,16,16,16]),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="laporan-gis.xlsx"']); }
 public function reportPdf(Request $r){ abort_if($r->user()->role==='PENGGUNA',403); $s=$this->stats($r); $rows=[];
  foreach(['perDusun'=>'Dusun','perRt'=>'RT','perRw'=>'RW','perBlok'=>'Blok'] as $k=>$label) foreach($s[$k] as $x)$rows[]=[$label,$x['label'],$x['total'],$x['lunas'],$x['belum'],$x['terpetakan'],number_format($x['sisa'],0,',','.')];
  return response(SimplePdf::table('Laporan GIS PBB '.$s['tahun'],['Kelompok','Wilayah','Total','Lunas','Belum','Terpetakan','Sisa'],$rows,[90,110,60,60,60,80,110]),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="laporan-gis.pdf"']); }
 public function exportGeojson(Request $r){ abort_if($r->user()->role==='PENGGUNA',403); return response(json_encode($this->geo()),200,['Content-Type'=>'application/geo+json','Content-Disposition'=>'attachment; filename="peta-pbb.geojson"']); }
 public function exportGpx(Request $r){ abort_if($r->user()->role==='PENGGUNA',403); $x='<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1" creator="PBB Manager" xmlns="http://www.topografix.com/GPX/1/1">';
  foreach($this->geo()['features'] as $f){$g=$f['geometry']??[];$rings=$g['type']==='Polygon'?($g['coordinates']??[]):($g['type']==='MultiPolygon'?array_map(fn($p)=>$p[0]??[],$g['coordinates']??[]):[]);
   foreach($rings as $ring){$name=htmlspecialchars((string)($f['properties']['name']??$f['properties']['nama_wp']??'Bidang'),ENT_XML1);$x.="<trk><name>$name</name><trkseg>";
    foreach($ring as $pt) if(is_array($pt)&&count($pt)>=2)$x.='<trkpt lat="'.htmlspecialchars((string)$pt[1],ENT_XML1).'" lon="'.htmlspecialchars((string)$pt[0],ENT_XML1).'"></trkpt>';
    $x.='</trkseg></trk>';}}
  return response($x.'</gpx>',200,['Content-Type'=>'application/gpx+xml','Content-Disposition'=>'attachment; filename="peta-pbb.gpx"']); }
 public function digitize(Request $r){ abort_if($r->user()->role!=='ADMIN',403);
  $d=$r->validate(['nama'=>'nullable|string|max:120','nop'=>'nullable|string|max:30','geometry'=>'required|array','geometry.type'=>'required|in:Polygon','geometry.coordinates'=>'required|array']);
  $ring=$d['geometry']['coordinates'][0]??null; if(!is_array($ring)||count($ring)<4) return back()->withErrors(['geometry'=>'Poligon minimal 4 titik.']);
  foreach($ring as $pt){if(!is_array($pt)||count($pt)<2||!is_numeric($pt[0])||!is_numeric($pt[1])||abs($pt[0])>180||abs($pt[1])>90) return back()->withErrors(['geometry'=>'Koordinat tidak valid.']);}
  if($ring[0]!==end($ring)) $ring[]=$ring[0]; $d['geometry']['coordinates'][0]=$ring;
  $geo=$this->geo(); $geo['features'][]=['type'=>'Feature','properties'=>['name'=>$d['nama']??null,'nama_wp'=>$d['nama']??null,'nop'=>$d['nop']??null,'fullNop'=>$d['nop']??null],'geometry'=>$d['geometry']];
  $dir=dirname(Storage::disk('local')->path('pbb-next/maps/wp.json')); if(!is_dir($dir))mkdir($dir,0775,true);
  $target=$dir.'/wp.json'; if(is_file($target))copy($target,$dir.'/wp.json.bak-'.now()->format('YmdHis'));
  $tmp=$target.'.tmp-'.bin2hex(random_bytes(4)); file_put_contents($tmp,json_encode($geo,JSON_UNESCAPED_SLASHES)); rename($tmp,$target);
  AuditLog::record('GIS_DIGITIZE','Map',$d['nop']??null,'Poligon baru digigitasi',$r->user()->id);
  return back()->with('success','Poligon baru tersimpan.'); }
 public function mapBackup(Request $r){ abort_if($r->user()->role!=='ADMIN',403); $p=$this->mapPath(); abort_if(!$p,404);
  return response()->download($p,'backup-peta-'.now()->format('YmdHis').'.geojson'); }
 public function mapClear(Request $r){ abort_if($r->user()->role!=='ADMIN',403); $r->validate(['konfirmasi'=>'required|in:HAPUS PETA']);
  $p=$this->mapPath(); if($p){copy($p,$p.'.bak-'.now()->format('YmdHis')); file_put_contents($p,json_encode(['type'=>'FeatureCollection','features'=>[]]));}
  AuditLog::record('GIS_CLEAR','Map','wp.json','Peta dikosongkan (cadangan dibuat)',$r->user()->id); return back()->with('success','Peta dikosongkan. Cadangan lama tersimpan.'); }

 // Layer wilayah persis PBB Next.js: poligon batas desa/dusun/RW/RT/blok dari
 // village.json (regionType) + statistik % lunas per wilayah (region-stats).
 private function villagePath(): ?string { foreach([Storage::disk('local')->path('pbb-next/maps/village.json'),storage_path('app/pbb-next/maps/village.json'),storage_path('app/pbb-next/storage-maps/village.json'),public_path('maps/village.json')] as $p) if(is_file($p)) return $p; return null; }
 private function regionStats(int $tahun): array {
  $stats=[]; $put=function($key,$total,$lunas) use (&$stats){ $stats[$key]=['total'=>(int)$total,'lunas'=>(int)$lunas,'percentage'=>$total>0?($lunas/$total)*100:0]; };
  $base=TaxData::where('tahun',$tahun);
  $agg=fn($q)=>$q->selectRaw("count(*) total,sum(case when payment_status='LUNAS' then 1 else 0 end) lunas");
  foreach($agg((clone $base)->whereNotNull('rt')->where('rt','<>','')->whereNotNull('rw')->where('rw','<>',''))->addSelect(['rt','rw'])->groupBy(['rt','rw'])->get() as $r)
   if(is_numeric($r->rt)&&is_numeric($r->rw)) $put('RT_'.(int)$r->rt.'RW_'.(int)$r->rw,$r->total,$r->lunas??0);
  foreach($agg((clone $base)->whereNotNull('rw')->where('rw','<>',''))->addSelect('rw')->groupBy('rw')->get() as $r)
   if(is_numeric($r->rw)) $put('RW_'.(int)$r->rw,$r->total,$r->lunas??0);
  foreach($agg((clone $base)->whereNotNull('dusun')->where('dusun','<>',''))->addSelect('dusun')->groupBy('dusun')->get() as $r){
   $d=strtoupper(trim((string)$r->dusun)); if($d!=='') $put('DUSUN_'.$d,$r->total,$r->lunas??0); }
  // Blok dari segmen NOP sebelum tanda '-' (3 digit), sama seperti Next.js.
  foreach($agg((clone $base)->where('nop','like','%-%'))->selectRaw("substr(nop,instr(nop,'-')-3,3) blok")->groupBy('blok')->get() as $r){
   $b=trim((string)$r->blok); if($b!=='') $put('BLOK_'.$b,$r->total,$r->lunas??0); }
  $all=$agg(clone $base)->first(); $put('DESA_TOTAL',$all->total??0,$all->lunas??0);
  return $stats;
 }
 public function regionLayers(Request $r){
  $cfg=VillageConfig::current();
  $user=$r->user();
  if($user) abort_if($user->role==='PENGGUNA',403);
  else abort_unless($cfg->enable_public_gis,404);
  $tahun=(int)$r->integer('tahun',$cfg->tahun_pajak);
  $p=$this->villagePath(); $geo=$p?json_decode(file_get_contents($p),true):null;
  if(!is_array($geo)||!isset($geo['features'])) $geo=['type'=>'FeatureCollection','features'=>[]];
  // Hanya properti wilayah yang diteruskan (tanpa data warga).
  $geo['features']=array_values(array_filter(array_map(function($f){
   if(!is_array($f)||!isset($f['geometry'])) return null;
   $pr=is_array($f['properties']??null)?$f['properties']:[];
   return ['type'=>'Feature','geometry'=>$f['geometry'],'properties'=>[
    'name'=>$pr['name']??null,'regionType'=>$pr['regionType']??'LAINNYA',
    'rt'=>$pr['rt']??'','rw'=>$pr['rw']??'','dusun'=>$pr['dusun']??'','blok'=>$pr['blok']??'']];
  },$geo['features'])));
  return response()->json(['tahun'=>$tahun,'geojson'=>$geo,'stats'=>$this->regionStats($tahun)],
   200,['Cache-Control'=>'no-store']);
 }
 // Detail WP belum bayar per wilayah/blok, seperti /api/region-unpaid Next.js:
 // klik wilayah -> daftar BELUM_LUNAS (20/halaman, urut ketetapan terbesar,
 // cari nama/NOP). Petugas (ADMIN/PENARIK) data lengkap; publik nama+NOP
 // tersensor, alamat hanya dusun/RT/RW, nominal ikut saklar show_nominal_pajak.
 public function regionUnpaid(Request $r){
  $cfg=VillageConfig::current();
  $user=$r->user();
  $officer=$user && in_array($user->role,['ADMIN','PENARIK'],true);
  if($user) abort_unless($officer,403);
  else abort_unless($cfg->enable_public_gis,403);
  $tahun=(int)$r->integer('tahun',$cfg->tahun_pajak);
  $type=strtoupper((string)$r->query('type','DESA'));
  $page=max(1,(int)$r->integer('page',1));
  $limit=min(20,max(1,(int)$r->integer('limit',20)));
  $q=TaxData::where('tahun',$tahun)->where('payment_status','BELUM_LUNAS');
  if($type==='RT' && $r->query('rt')!==null && $r->query('rw')!==null)
   $q->whereRaw('cast(rt as integer)=? and cast(rw as integer)=?',[(int)$r->query('rt'),(int)$r->query('rw')]);
  elseif($type==='RW' && $r->query('rw')!==null)
   $q->whereRaw('cast(rw as integer)=?',[(int)$r->query('rw')]);
  elseif($type==='DUSUN' && $r->query('dusun'))
   $q->where('dusun','like','%'.str_replace(['%','_'],['\\%','\\_'],(string)$r->query('dusun')).'%');
  elseif($type==='BLOK' && $r->query('blok'))
   // Blok = 3 digit segmen NOP sebelum tanda '-', sama seperti Next.js.
   $q->whereRaw("substr(nop,instr(nop,'-')-3,3)=?",[str_pad((string)$r->query('blok'),3,'0',STR_PAD_LEFT)]);
  $search=trim((string)$r->query('search',''));
  if($search!==''){
   $digits=preg_replace('/\D/','',$search);
   $like='%'.str_replace(['%','_'],['\\%','\\_'],$search).'%';
   $q->where(function($x) use($like,$digits){
    $x->where('nama_wp','like',$like);
    if(strlen($digits)>=3) $x->orWhereRaw("replace(replace(nop,'.',''),'-','') like ?",['%'.$digits.'%']);
   });
  }
  $totalCount=(clone $q)->count();
  $showNominal=$officer || (bool)$cfg->show_nominal_pajak;
  $totalPiutang=$showNominal?(float)(clone $q)->sum('ketetapan'):0;
  $rows=$q->orderByDesc('ketetapan')->forPage($page,$limit)
   ->get(['id','nop','nama_wp','ketetapan','sisa_tagihan','alamat_objek','rt','rw','dusun']);
  $maskName=function($n){$a=preg_split('/\s+/',trim((string)$n),-1,PREG_SPLIT_NO_EMPTY);
   return ($a[0]??'').(count($a)>1?' '.implode(' ',array_map(fn($x)=>mb_substr($x,0,1).'.',array_slice($a,1))):'');};
  $maskNop=function($nop){$d=preg_replace('/\D/','',(string)$nop);
   return strlen($d)===18
    ? substr($d,0,2).'.'.substr($d,2,2).'.'.substr($d,4,3).'.'.substr($d,7,3).'.'.substr($d,10,3).'-XXXX.X'
    : substr((string)$nop,0,max(0,strlen((string)$nop)-5)).'XXXXX';};
  $data=$rows->map(fn($t)=>$officer ? [
    'id'=>$t->id,'nop'=>$t->nop,'nama_wp'=>$t->nama_wp,'ketetapan'=>(float)$t->ketetapan,
    'sisa_tagihan'=>(float)$t->sisa_tagihan,'alamat_objek'=>$t->alamat_objek,
    'rt'=>$t->rt,'rw'=>$t->rw,'dusun'=>$t->dusun,
   ] : [
    'id'=>$t->id,'nop'=>$maskNop($t->nop),'nama_wp'=>$maskName($t->nama_wp),
    'ketetapan'=>$showNominal?(float)$t->ketetapan:null,
    'sisa_tagihan'=>$showNominal?(float)$t->sisa_tagihan:null,
    'alamat_objek'=>trim(implode(' ',array_filter([$t->dusun,$t->rt?"RT {$t->rt}":null,$t->rw?"RW {$t->rw}":null]))),
    'rt'=>$t->rt,'rw'=>$t->rw,'dusun'=>$t->dusun,
   ])->values();
  return response()->json([
   'data'=>$data,'totalPiutang'=>$showNominal?$totalPiutang:null,'totalCount'=>$totalCount,
   'page'=>$page,'hasMore'=>($page*$limit)<$totalCount,'officer'=>$officer,'tahun'=>$tahun,
  ],200,['Cache-Control'=>'no-store']);
 }
}
