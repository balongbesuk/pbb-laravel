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
 // Pengajuan publik BARU/MUTASI/PECAH/SPOP (paritas Next.js).
 public function submissionForm(Request $r) {
  $cfg=VillageConfig::current();
  $q=strtoupper((string)$r->query('type',''));
  if ($q==='LSPOP') $q='SPOP';
  $type=in_array($q,['BARU','MUTASI','PECAH','SPOP'],true)?$q
   :($r->path()==='spop'?'SPOP':'BARU');
  // Prefill hanya sesudah PIN benar untuk tax_id itu, agar NOP utuh
  // tidak bocor ke pengunjung yang belum terverifikasi.
  $tax=null; $taxId=(int)$r->query('tax_id',0);
  if ($taxId && in_array($type,['MUTASI','PECAH','SPOP'],true)
   && $r->session()->get('pin_verified.'.$taxId)) {
   $t=TaxData::find($taxId);
   if ($t) $tax=['id'=>$t->id,'nop'=>$t->nop,'nama_wp'=>$t->nama_wp,
    'alamat_objek'=>$t->alamat_objek,'dusun'=>$t->dusun,'rt'=>$t->rt,'rw'=>$t->rw,
    'luas_tanah'=>$t->luas_tanah,'luas_bangunan'=>$t->luas_bangunan,'tahun'=>$t->tahun];
  }
  return Inertia::render('Submission/Form',[
   'village'=>[...$cfg->toArray(),'email'=>$cfg->email,'kode_pos'=>$cfg->kode_pos,
    'logo_url'=>\App\Services\SubmissionLetter::logoUrl($cfg)],
   'initialType'=>$type,'tax'=>$tax]);
 }
 public function submissionStore(Request $r) {
  $p=\App\Services\SubmissionInput::validate($r);
  $data=$p['data'];
  if ($r->hasFile('sket'))
   $data['sket_path']=$r->file('sket')->store('pengajuan/sket','local');
  $code=self::submissionCode($p['type']);
  $s=Submission::create(['code'=>$code,'type'=>$p['type'],'nop'=>$p['nop'],
   'nama_pemohon'=>$p['nama_pemohon'],'alamat'=>$p['alamat'],
   'telepon'=>$p['telepon'],'keterangan'=>$p['keterangan'],'data'=>$data]);
  AuditLog::record('SUBMISSION_CREATE','Submission',$s->code,$s->type.' oleh '.$s->nama_pemohon);
  $adminIds=User::where('role','ADMIN')->pluck('id')->all();
  AppNotification::notify($adminIds,'Pengajuan '.$s->type.' masuk',
   $s->code.' oleh '.$s->nama_pemohon,'/pengajuan-masuk');
  PushNotifier::sendToUsers($adminIds,
   'Pengajuan '.$s->type.' masuk',$s->code.' oleh '.$s->nama_pemohon,'/pengajuan-masuk');
  return back()->with('success','Pengajuan diterima. Kode: '.$s->code)
   ->with('submission_code',$s->code)->with('submission_type',$s->type);
 }
 /** Pratinjau dokumen cetak tanpa menyimpan. Error validasi sebagai JSON 422. */
 public function submissionPreview(Request $r) {
  try {
   $p=\App\Services\SubmissionInput::validate($r);
   $sket=\App\Services\SubmissionInput::sketDataUri($r);
  } catch (\Illuminate\Validation\ValidationException $e) {
   return response()->json(['message'=>'Data pengajuan belum lengkap.',
    'errors'=>$e->errors()],422);
  }
  if (!$sket && $r->hasFile('sket')) {
   $file=$r->file('sket');
   $sket='data:'.$file->getMimeType().';base64,'.base64_encode(file_get_contents($file->getRealPath()));
  }
  $cfg=VillageConfig::current();
  $html=$p['type']==='SPOP'
   ? \App\Services\SpopPrint::html($p['data']['spop']??self::legacySpop($p),$cfg,$sket)
   : \App\Services\SubmissionLetter::html($p,$cfg);
  return response($html,200,['Content-Type'=>'text/html; charset=UTF-8',
   'Cache-Control'=>'private, no-store']);
 }
 /** Cek status publik dengan kode pengajuan, nama tersensor. */
 public function submissionStatus(Request $r) {
  $code=strtoupper(trim((string)$r->query('code','')));
  $s=$code!==''?Submission::where('code',$code)->first():null;
  return Inertia::render('Submission/Status',['submission'=>$s?[
   'code'=>$s->code,'type'=>$s->type,'status'=>$s->status,
   'catatan_admin'=>$s->catatan_admin,
   'created_at'=>$s->created_at?->toIso8601String(),
   'nama_pemohon_tersensor'=>self::maskName($s->nama_pemohon)]:null]);
 }
 public function submissions(Request $r) {
  $q=trim((string)$r->query('q',''));
  $rows=Submission::with('processor:id,name')->latest()
   ->when($r->query('type'),fn($x,$v)=>$v==='LSPOP'
     ?$x->whereIn('type',['SPOP','LSPOP']):$x->where('type',$v))
   ->when($r->query('status'),fn($x,$v)=>$x->where('status',$v))
   ->when($q!=='',function($x) use ($q){
     $like='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$q).'%';
     $x->where(fn($y)=>$y->where('code','like',$like)
      ->orWhere('nama_pemohon','like',$like)->orWhere('nop','like',$like));
    })
   ->paginate(25)->withQueryString();
  return Inertia::render('Submission/Index',['rows'=>$rows,
   'filters'=>['type'=>$r->query('type'),'status'=>$r->query('status'),'q'=>$q?:null]]);
 }
 public function submissionProcess(Request $r, Submission $submission) {
  $d=$r->validate(['status'=>'required|in:DIAJUKAN,DIPROSES,SELESAI,DITOLAK','catatan_admin'=>'nullable|string|max:2000']);
  $submission->update($d+['processed_by'=>$r->user()->id]);
  // MUTASI selesai: terapkan nama pemilik baru (format baru atau lama)
  // ke data pajak dengan NOP lama.
  if ($submission->type==='MUTASI' && $d['status']==='SELESAI') {
   $data=is_array($submission->data)?$submission->data:[];
   $namaBaru=$data['baru'][0]['nama_wp']??$data['nama_baru']??null;
   $nopLama=$data['lama']['nop']??$submission->nop;
   if ($namaBaru && $nopLama)
    TaxData::where('nop',$nopLama)->update(['nama_wp'=>$namaBaru]);
  }
  AuditLog::record('SUBMISSION_PROCESS','Submission',$submission->code,$d['status'],$r->user()->id);
  return back()->with('success','Pengajuan diperbarui.');
 }
 /** Kode pengajuan: awalan jenis dan tanggal, lalu 8 karakter acak. */
 private static function submissionCode(string $type): string {
  do {
   $code=$type.'-'.now('Asia/Jakarta')->format('Ymd').'-'
    .strtoupper(Str::random(8));
  } while (Submission::where('code',$code)->exists());
  return $code;
 }
 private static function maskName(string $name): string {
  $parts=preg_split('/\s+/',trim($name))?:[];
  if (!$parts) return '';
  return $parts[0].(count($parts)>1
   ?' '.implode(' ',array_map(fn($x)=>substr($x,0,1).'.',array_slice($parts,1))):'');
 }
 /** SPOP lama tanpa data.spop dirender sebagai formulir dasar. */
 public static function legacySpop(array $p): array {
  return ['namaSubjekPajak'=>$p['nama_pemohon']??'','nop'=>$p['nop']??'',
   'namaPenandatangan'=>$p['nama_pemohon']??''];
 }
 // GIS privat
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
 // Arsip E-SPPT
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
   ?' Teks terbaca'.($scan['nop']?', NOP terdeteksi '.$scan['nop']:'').', periksa di pratinjau lalu simpan koreksi.'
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
 // Transfer antarpetugas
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
 // Log aktivitas
 public function activityLog() {
  return Inertia::render('ActivityLog',['rows'=>AuditLog::with('actor:id,name')->latest()->paginate(50)]);
 }
 // Bapenda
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
