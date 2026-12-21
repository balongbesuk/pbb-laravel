<?php
namespace App\Http\Controllers;
use App\Models\{AppNotification,ArchiveFile,AuditLog,Submission,TaxData,TransferRequest,User,VillageConfig};
use App\Services\ArchivePdfParser;
use App\Services\BapendaSync;
use App\Services\PushNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class ModuleController extends Controller {
 // --- SPOP/LSPOP/MUTASI/PECAH ---
 public function submissionForm(Request $r) {
  $type=in_array($r->query('type'),['SPOP','LSPOP','MUTASI','PECAH'],true)?$r->query('type'):'SPOP';
  return Inertia::render('Submission/Form',['village'=>VillageConfig::current(),'initialType'=>$type]);
 }
 public function submissionStore(Request $r) {
  $d=$r->validate(['type'=>'required|in:SPOP,LSPOP,MUTASI,PECAH','nop'=>'nullable|required_if:type,PECAH|string|max:30','nama_pemohon'=>'required|string|max:150',
   'alamat'=>'nullable|string|max:255','telepon'=>'nullable|string|max:30','keterangan'=>'nullable|string|max:2000','data'=>'nullable|array',
   'data.nama_baru'=>'nullable|string|max:150',
   // Pecah SPPT (pemecahan, seperti Mutasi/Pemecahan di Next): dasar + minimal 2 bidang hasil pecahan.
   'data.dasar'=>'nullable|required_if:type,PECAH|in:JUAL_BELI,HIBAH,WARIS',
   'data.bidang'=>'nullable|required_if:type,PECAH|array|min:2|max:20',
   'data.bidang.*.nama_wp'=>'required_with:data.bidang|string|max:150',
   'data.bidang.*.alamat'=>'nullable|string|max:255',
   'data.bidang.*.luas_tanah'=>'required_with:data.bidang|numeric|min:0|max:10000000',
   'data.bidang.*.luas_bangunan'=>'nullable|numeric|min:0|max:10000000']);
  if ($d['type']!=='PECAH') { unset($d['data']['dasar'],$d['data']['bidang']); }
  if ($d['type']!=='MUTASI') { unset($d['data']['nama_baru']); }
  $s=Submission::create($d+['code'=>strtoupper($d['type']).'-'.now()->format('Ymd').'-'.strtoupper(Str::random(6))]);
  AuditLog::record('SUBMISSION_CREATE','Submission',$s->code,$s->type.' oleh '.$s->nama_pemohon);
  $adminIds=User::where('role','ADMIN')->pluck('id')->all();
  AppNotification::notify($adminIds,'Pengajuan '.$s->type.' masuk',
   $s->code.' oleh '.$s->nama_pemohon,'/pengajuan-masuk');
  PushNotifier::sendToUsers($adminIds,
   'Pengajuan '.$s->type.' masuk',$s->code.' oleh '.$s->nama_pemohon,'/pengajuan-masuk');
  return back()->with('success','Pengajuan diterima. Kode: '.$s->code);
 }
 public function submissions(Request $r) {
  return Inertia::render('Submission/Index',['rows'=>Submission::latest()->paginate(25),
   'filters'=>$r->only(['type','status'])]);
 }
 public function submissionProcess(Request $r, Submission $submission) {
  $d=$r->validate(['status'=>'required|in:DIAJUKAN,DIPROSES,SELESAI,DITOLAK','catatan_admin'=>'nullable|string|max:2000']);
  $submission->update($d+['processed_by'=>$r->user()->id]);
  // MUTASI selesai: terapkan nama pemilik baru bila ada di data
  if ($submission->type==='MUTASI' && $d['status']==='SELESAI' && $submission->nop && !empty($submission->data['nama_baru'])) {
   TaxData::where('nop',$submission->nop)->update(['nama_wp'=>$submission->data['nama_baru']]);
  }
  AuditLog::record('SUBMISSION_PROCESS','Submission',$submission->code,$d['status'],$r->user()->id);
  return back()->with('success','Pengajuan diperbarui.');
 }
 // --- GIS privat ---
 public function gis() { return Inertia::render('Gis'); }
 public function gisData(Request $r) {
  abort_if($r->user()->role==='PENGGUNA',403);
  $path=Storage::disk('local')->path('pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/storage-maps/wp.json');
  if (!is_file($path)) return response()->json(['type'=>'FeatureCollection','features'=>[]]);
  $geo=json_decode(file_get_contents($path),true);
  if (!is_array($geo)) return response()->json(['type'=>'FeatureCollection','features'=>[]]);
  // Perkaya status bayar + layer wilayah (desa/dusun/RW/RT) tahun berjalan
  // untuk pewarnaan dan toggle/filter layer peta petugas.
  $cfg=VillageConfig::current();
  $tax=TaxData::where('tahun',$cfg->tahun_pajak)->get()
   ->keyBy(fn($t)=>preg_replace('/\D/','',$t->nop));
  foreach($geo['features']??[] as $i=>$f){
   $nop=preg_replace('/\D/','',(string)($f['properties']['fullNop']??$f['properties']['nop']??''));
   $t=$tax[$nop]??null;
   $geo['features'][$i]['properties']['payment_status']=$t?->payment_status;
   $geo['features'][$i]['properties']['desa']=$cfg->nama_desa ?: null;
   $geo['features'][$i]['properties']['dusun']=$t?->dusun;
   $geo['features'][$i]['properties']['rw']=$t?->rw;
   $geo['features'][$i]['properties']['rt']=$t?->rt;
   if ($t) $geo['features'][$i]['properties']['nama_wp']=$t->nama_wp;
  }
  return response()->json($geo,200,['Content-Type'=>'application/geo+json','Cache-Control'=>'private, no-store']);
 }
 public function gisUpload(Request $r) {
  $r->validate(['file'=>'required|file|max:51200']);
  $json=file_get_contents($r->file('file')->getRealPath());
  $decoded=json_decode($json,true);
  if (!is_array($decoded) || ($decoded['type']??null)!=='FeatureCollection') return back()->with('error','File harus GeoJSON FeatureCollection.');
  // File batas wilayah (regionType desa/dusun/RW/RT/blok, seperti village.json
  // Next.js) disimpan terpisah dari bidang WP.
  $isRegion=collect($decoded['features']??[])->contains(fn($f)=>isset($f['properties']['regionType']));
  $target=$isRegion?'pbb-next/maps/village.json':'pbb-next/maps/wp.json';
  Storage::disk('local')->put($target,$json);
  AuditLog::record('GIS_UPLOAD','Map',basename($target),count($decoded['features']??[]).' poligon',$r->user()->id);
  return back()->with('success','Peta privat diperbarui.');
 }

 // Edit satu poligon (ADMIN saja, sama seperti unggah): validasi geometri,
 // cocokkan NOP agar tidak salah bidang, backup file lama, tulis atomik, audit.
 public function gisUpdate(Request $r) {
  $d=$r->validate(['index'=>'required|integer|min:0','expected_nop'=>'nullable|string|max:30',
   'geometry'=>'required|array','geometry.type'=>'required|in:Polygon,MultiPolygon',
   'geometry.coordinates'=>'required|array']);
  $error=self::validateGeometry($d['geometry']);
  if ($error) return back()->with('error',$error);
  $path=Storage::disk('local')->path('pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/maps/wp.json');
  if (!is_file($path)) $path=storage_path('app/pbb-next/storage-maps/wp.json');
  if (!is_file($path)) return back()->with('error','Belum ada peta untuk diedit.');
  $geo=json_decode(file_get_contents($path),true);
  if (!is_array($geo) || !isset($geo['features'][$d['index']]))
   return back()->with('error','Bidang tidak ditemukan; muat ulang peta.');
  $feature=&$geo['features'][$d['index']];
  $nop=(string)($feature['properties']['fullNop']??$feature['properties']['nop']??'');
  if (!empty($d['expected_nop']) && preg_replace('/\D/','',$d['expected_nop'])!==preg_replace('/\D/','',$nop))
   return back()->with('error','Bidang berubah sejak dimuat; muat ulang peta sebelum mengedit.');
  unset($feature['properties']['payment_status']); // status bayar hanya perkayaan baca, jangan disimpan
  $feature['geometry']=$d['geometry'];
  $dir=dirname(Storage::disk('local')->path('pbb-next/maps/wp.json'));
  if (!is_dir($dir)) mkdir($dir,0775,true);
  $target=$dir.'/wp.json';
  if (is_file($target)) copy($target,$dir.'/wp.json.bak-'.now()->format('YmdHis'));
  $tmp=$target.'.tmp-'.bin2hex(random_bytes(4));
  file_put_contents($tmp,json_encode($geo,JSON_UNESCAPED_SLASHES));
  rename($tmp,$target);
  AuditLog::record('GIS_EDIT','Map',$nop?:('index '.$d['index']),'Poligon diperbarui',$r->user()->id);
  return back()->with('success','Poligon tersimpan. Cadangan peta lama dibuat.');
 }
 private static function validateGeometry(array $g): ?string {
  $polys=$g['type']==='Polygon' ? [$g['coordinates']] : $g['coordinates'];
  $points=0;
  foreach ($polys as $rings) {
   if (!is_array($rings) || !$rings) return 'Geometri tidak valid.';
   foreach ($rings as $ring) {
    if (!is_array($ring) || count($ring)<4) return 'Setiap cincin poligon minimal 4 titik.';
    foreach ($ring as $pt) {
     if (!is_array($pt) || count($pt)<2 || !is_numeric($pt[0]) || !is_numeric($pt[1]))
      return 'Titik koordinat tidak valid.';
     if ($pt[0]<-180 || $pt[0]>180 || $pt[1]<-90 || $pt[1]>90)
      return 'Koordinat di luar rentang bumi.';
     if (++$points>5000) return 'Poligon terlalu besar (maks 5000 titik).';
    }
    $first=$ring[0]; $last=$ring[count($ring)-1];
    if ((float)$first[0]!==(float)$last[0] || (float)$first[1]!==(float)$last[1])
     return 'Cincin poligon harus tertutup (titik awal = titik akhir).';
   }
  }
  return null;
 }
 // --- Arsip E-SPPT dasar ---
 public function archive(Request $r) {
  return Inertia::render('Archive',['rows'=>ArchiveFile::latest()
   ->paginate(25,['id','nop','tahun','nama_file','mime','size','scan_status','detected_nop','detected_tahun','detected_nama','detected_alamat','detected_nominal','nama_wp','alamat','nominal','review_status','extracted_text','ocr_text','created_at'])]);
 }
 public function archiveUpload(Request $r) {
  $d=$r->validate(['file'=>'required|file|max:20480|mimes:pdf,jpg,jpeg,png','nop'=>'nullable|string|max:30','tahun'=>'nullable|integer']);
  $f=$r->file('file'); $path=$f->store('arsip','local');
  $scan=ArchivePdfParser::parse(Storage::disk('local')->path($path),$f->getMimeType());
  // NOP/tahun hanya dari isian eksplisit pengunggah; hasil deteksi = draf pratinjau.
  $a=ArchiveFile::create(['nop'=>$d['nop']??null,'tahun'=>$d['tahun']??null,
   'review_status'=>(($d['nop']??null) && ($d['tahun']??null))?'CONFIRMED':'PENDING',
   'nama_file'=>$f->getClientOriginalName(),'path'=>$path,'mime'=>$f->getMimeType(),'size'=>$f->getSize(),
   'uploaded_by'=>$r->user()->id,'scan_status'=>$scan['status'],'extracted_text'=>$scan['text'],
   'detected_nop'=>$scan['nop'],'detected_tahun'=>$scan['tahun'],'detected_nama'=>$scan['nama']??null,'detected_alamat'=>$scan['alamat']??null,'detected_nominal'=>$scan['nominal']??null,'sha256'=>hash_file('sha256',Storage::disk('local')->path($path))]);
  AuditLog::record('ARCHIVE_UPLOAD','ArchiveFile',$a->nama_file,$a->nop.' ['.$scan['status'].']',$r->user()->id);
  return back()->with('success','Arsip tersimpan.'.($scan['status']==='TEXT_EXTRACTED'
   ?' Teks terbaca'.($scan['nop']?', NOP terdeteksi '.$scan['nop']:'').' — periksa di pratinjau lalu simpan koreksi.'
   :' '.$scan['reason']));
 }
 public function archiveDownload(ArchiveFile $archive) {
  abort_unless(Storage::disk('local')->exists($archive->path),404);
  return Storage::disk('local')->download($archive->path,$archive->nama_file);
 }
 public function archiveRescan(Request $r, ArchiveFile $archive) {
  abort_unless(Storage::disk('local')->exists($archive->path),404);
  $scan=ArchivePdfParser::parse(Storage::disk('local')->path($archive->path),$archive->mime);
  $archive->update(['scan_status'=>$scan['status'],'extracted_text'=>$scan['text'],
   'detected_nop'=>$scan['nop'],'detected_tahun'=>$scan['tahun'],'detected_nama'=>$scan['nama']??null,'detected_alamat'=>$scan['alamat']??null,'detected_nominal'=>$scan['nominal']??null,'review_status'=>'PENDING']);
  AuditLog::record('ARCHIVE_RESCAN','ArchiveFile',$archive->nama_file,$scan['status'],$r->user()->id);
  return back()->with($scan['status']==='TEXT_EXTRACTED'?'success':'error',
   $scan['status']==='TEXT_EXTRACTED'?'Parse ulang: teks PDF terbaca.':$scan['reason']);
 }

 // Simpan koreksi pratinjau (ADMIN): satu-satunya jalur deteksi masuk ke arsip.
 // Hanya metadata arsip yang berubah, data pajak tidak disentuh.
 public function archiveConfirm(Request $r, ArchiveFile $archive) {
  $d=$r->validate(['nop'=>'required|string|max:30','tahun'=>'required|integer|min:2000|max:2100','nama'=>'nullable|string|max:150','alamat'=>'nullable|string|max:255','nominal'=>'nullable|integer|min:0']);
  $digits=preg_replace('/\D/','',$d['nop']);
  if (strlen($digits)!==18) return back()->with('error','NOP harus 18 digit.');
  $nop=substr($digits,0,2).'.'.substr($digits,2,2).'.'.substr($digits,4,3).'.'.substr($digits,7,3)
      .'.'.substr($digits,10,3).'-'.substr($digits,13,4).'.'.substr($digits,17,1);
  $archive->update(['nop'=>$nop,'tahun'=>$d['tahun'],'nama_wp'=>$d['nama']??$archive->detected_nama,'alamat'=>$d['alamat']??$archive->detected_alamat,'nominal'=>$d['nominal']??$archive->detected_nominal,'review_status'=>'CONFIRMED',
   'reviewed_by'=>$r->user()->id,'reviewed_at'=>now()]);
  AuditLog::record('ARCHIVE_CONFIRM','ArchiveFile',$archive->nama_file,$nop.'/'.$d['tahun'],$r->user()->id);
  return back()->with('success','Koreksi arsip tersimpan: '.$nop.' tahun '.$d['tahun'].'.');
 }

 // Impor arsip massal: banyak PDF sekaligus atau satu ZIP berisi PDF.
 // Tiap file di-parse jadi draf pratinjau; duplikat (sha256) dilewati.
 public function archiveBulk(Request $r) {
  $r->validate(['files'=>'required|array|min:1|max:200','files.*'=>'file|max:51200']);
  $counts=['masuk'=>0,'terbaca'=>0,'tanpa_teks'=>0,'duplikat'=>0,'gagal'=>0];
  foreach ($r->file('files') as $f) {
   $ext=strtolower($f->getClientOriginalExtension());
   if ($ext==='zip') $this->importArchiveZip($f->getRealPath(),$r->user()->id,$counts);
   elseif ($ext==='pdf') $this->importArchivePdf($f->getRealPath(),$f->getClientOriginalName(),$r->user()->id,$counts);
   else $counts['gagal']++;
  }
  AuditLog::record('ARCHIVE_BULK','ArchiveFile',null,json_encode($counts),$r->user()->id);
  return back()->with('success',"Impor massal: {$counts['masuk']} arsip masuk ({$counts['terbaca']} teks terbaca, "
   ."{$counts['tanpa_teks']} tanpa lapisan teks), {$counts['duplikat']} duplikat dilewati, {$counts['gagal']} gagal. "
   .'Periksa draf di pratinjau lalu simpan koreksi.');
 }
 private function importArchiveZip(string $zipPath,int $userId,array &$counts): void {
  if (!class_exists('ZipArchive')) { $counts['gagal']++; return; }
  $zip=new \ZipArchive();
  if ($zip->open($zipPath)!==true) { $counts['gagal']++; return; }
  $total=0;
  for ($i=0;$i<min($zip->numFiles,500);$i++) {
   $name=$zip->getNameIndex($i); $stat=$zip->statIndex($i);
   if (!$name || str_ends_with($name,'/') || strtolower(pathinfo($name,PATHINFO_EXTENSION))!=='pdf') continue;
   if (($stat['size']??0)>20*1024*1024 || ($total+=($stat['size']??0))>200*1024*1024) { $counts['gagal']++; continue; }
   $tmp=tempnam(sys_get_temp_dir(),'sppt'); file_put_contents($tmp,$zip->getFromIndex($i));
   $this->importArchivePdf($tmp,basename($name),$userId,$counts); @unlink($tmp);
  }
  $zip->close();
 }
 private function importArchivePdf(string $path,string $name,int $userId,array &$counts): void {
  if (!is_file($path) || filesize($path)>20*1024*1024) { $counts['gagal']++; return; }
  $sha=hash_file('sha256',$path);
  if (ArchiveFile::where('sha256',$sha)->exists()) { $counts['duplikat']++; return; }
  $stored='arsip/'.$sha.'.pdf';
  Storage::disk('local')->put($stored,file_get_contents($path));
  $scan=ArchivePdfParser::parse(Storage::disk('local')->path($stored),'application/pdf');
  ArchiveFile::create(['nama_file'=>$name,'path'=>$stored,'mime'=>'application/pdf',
   'size'=>filesize($path),'uploaded_by'=>$userId,'sha256'=>$sha,'review_status'=>'PENDING',
   'scan_status'=>$scan['status'],'extracted_text'=>$scan['text'],'detected_nop'=>$scan['nop'],
   'detected_tahun'=>$scan['tahun'],'detected_nama'=>$scan['nama']??null,
   'detected_alamat'=>$scan['alamat']??null,'detected_nominal'=>$scan['nominal']??null]);
  $counts['masuk']++; $counts[$scan['status']==='TEXT_EXTRACTED'?'terbaca':'tanpa_teks']++;
 }
 public function archiveDestroy(Request $r, ArchiveFile $archive) {
  Storage::disk('local')->delete($archive->path); $archive->delete();
  AuditLog::record('ARCHIVE_DELETE','ArchiveFile',$archive->nama_file,null,$r->user()->id);
  return back()->with('success','Arsip dihapus.');
 }
 // --- Transfer antarpetugas ---
 public function transfers(Request $r) {
  $rows=TransferRequest::with(['tax:id,nop,nama_wp','sender:id,name','receiver:id,name'])
   ->when($r->user()->role!=='ADMIN',fn($q)=>$q->where(fn($x)=>$x->where('sender_id',$r->user()->id)->orWhere('receiver_id',$r->user()->id)))
   ->latest()->paginate(25);
  return Inertia::render('Transfers',['rows'=>$rows,
   'officers'=>User::whereIn('role',['ADMIN','PENARIK'])->orderBy('name')->get(['id','name','role'])]);
 }
 public function transferStore(Request $r) {
  $d=$r->validate(['tax_data_id'=>'required|exists:tax_data,id','receiver_id'=>'required|exists:users,id','message'=>'nullable|string|max:500']);
  $tax=TaxData::findOrFail($d['tax_data_id']);
  abort_if($r->user()->role==='PENARIK' && $tax->penarik_id!==$r->user()->id,403);
  abort_if((int)$d['receiver_id']===$r->user()->id,422,'Penerima tidak boleh diri sendiri.');
  $t=TransferRequest::create($d+['sender_id'=>$r->user()->id,'type'=>'GIVE','status'=>'PENDING']);
  AuditLog::record('TRANSFER_CREATE','TransferRequest',(string)$t->id,$tax->nop,$r->user()->id);
  AppNotification::notify([$t->receiver_id],'Permintaan transfer WP',
   $tax->nama_wp.' ('.$tax->nop.') menunggu persetujuan Anda.','/transfer');
  PushNotifier::sendToUsers([$t->receiver_id],'Permintaan transfer WP',
   $tax->nama_wp.' ('.$tax->nop.') menunggu persetujuan Anda.','/transfer');
  return back()->with('success','Permintaan transfer dibuat, menunggu penerima.');
 }
 public function transferRespond(Request $r, TransferRequest $transfer) {
  $d=$r->validate(['status'=>'required|in:ACCEPTED,REJECTED']);
  abort_if($transfer->receiver_id!==$r->user()->id && $r->user()->role!=='ADMIN',403);
  abort_if($transfer->status!=='PENDING',422,'Transfer sudah diproses.');
  if ($d['status']==='ACCEPTED') $transfer->tax->update(['penarik_id'=>$transfer->receiver_id]);
  $transfer->update(['status'=>$d['status']]);
  AuditLog::record('TRANSFER_'.$d['status'],'TransferRequest',(string)$transfer->id,$transfer->tax->nop,$r->user()->id);
  if ($transfer->sender_id!==$r->user()->id)
   AppNotification::notify([$transfer->sender_id],'Transfer WP '.$d['status'],
    $transfer->tax->nama_wp.' ('.$transfer->tax->nop.') '.strtolower($d['status']).' oleh '.$r->user()->name.'.','/transfer');
  return back()->with('success','Transfer '.$d['status'].'.');
 }
 // --- Log aktivitas ---
 public function activityLog() {
  return Inertia::render('ActivityLog',['rows'=>AuditLog::with('actor:id,name')->latest()->paginate(50)]);
 }
 // --- Bapenda ---
 public function bapendaCheck(Request $r, BapendaSync $svc) {
  $d=$r->validate(['nop'=>'required|string','tahun'=>'required|integer']);
  $res=$svc->sync($d['nop'],(int)$d['tahun'],$r->user()?->id);
  return response()->json($res['body'],$res['status']);
 }
 public function bapendaBulk(Request $r, BapendaSync $svc) {
  $tahun=(int)$r->integer('tahun',VillageConfig::current()->tahun_pajak);
  $rows=TaxData::visibleTo($r->user())->where('tahun',$tahun)->where('payment_status','!=','LUNAS')->limit(50)->get();
  $paid=0; foreach($rows as $t){ $res=$svc->sync($t->nop,$tahun,$r->user()->id); if(!empty($res['body']['isPaid'])) $paid++; }
  return back()->with('success',"Sinkron Bapenda: $paid dari ".count($rows)." menjadi lunas.");
 }
}
