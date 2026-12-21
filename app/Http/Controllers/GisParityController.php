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
  $out=['tahun'=>$tahun];
  foreach(['dusun'=>'perDusun','rt'=>'perRt','rw'=>'perRw','blok'=>'perBlok'] as $col=>$key){
   $rows=(clone $base)->selectRaw("coalesce($col,'-') label,count(*) total,sum(case when payment_status='LUNAS' then 1 else 0 end) lunas,sum(case when payment_status='BELUM_LUNAS' then 1 else 0 end) belum,sum(ketetapan) target,sum(pembayaran) terbayar,sum(sisa_tagihan) sisa")->groupBy($col)->orderBy($col)->get();
   // terpetakan per kelompok
   $tax=(clone $base)->get(['nop',$col]); $cnt=[]; foreach($tax as $t){if(isset($mapped[preg_replace('/\D/','',$t->nop)])){$k=$t->$col?:'-';$cnt[$k]=($cnt[$k]??0)+1;}}
   $out[$key]=$rows->map(fn($x)=>[$col=>$x->label,'label'=>$x->label,'total'=>(int)$x->total,'lunas'=>(int)$x->lunas,'belum'=>(int)$x->belum,'target'=>(float)$x->target,'terbayar'=>(float)$x->terbayar,'sisa'=>(float)$x->sisa,'terpetakan'=>$cnt[$x->label]??0])->values();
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
}
