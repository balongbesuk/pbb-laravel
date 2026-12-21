<?php
namespace Tests\Feature;
use App\Models\{ArchiveFile,AuditLog,Submission,TaxData,TransferRequest,User,VillageConfig};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ModulesTest extends TestCase {
 use RefreshDatabase;
 private User $admin; private User $penarik; private User $penarik2; private TaxData $tax;
 protected function setUp(): void {
  parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026,'enable_bapenda_sync'=>true]);
  $this->admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $this->penarik=User::create(['name'=>'Petugas','username'=>'petugas','password'=>'password12345','role'=>'PENARIK','must_change_password'=>false]);
  $this->penarik2=User::create(['name'=>'Petugas2','username'=>'petugas2','password'=>'password12345','role'=>'PENARIK','must_change_password'=>false]);
  $this->tax=TaxData::create(['nop'=>'35.17.040.019.006-0093.0','nama_wp'=>'Budi','alamat_objek'=>'Jl A',
   'ketetapan'=>100000,'sisa_tagihan'=>100000,'tahun'=>2026,'dusun'=>'Krajan','payment_status'=>'BELUM_LUNAS','penarik_id'=>$this->penarik->id]);
 }
 public function test_bapenda_sync_marks_lunas(): void {
  $html='<table><tr>'.implode('',array_map(fn($c)=>"<td>$c</td>",['2026','x','x','x','0','x','x','x','x','15-AGT-26'])).'</tr></table>';
  Http::fake(['*'=>Http::response($html,200)]);
  $this->postJson('/api/check-bapenda',['nop'=>'351704001900600930','tahun'=>2026])
   ->assertOk()->assertJson(['success'=>true,'isPaid'=>true]);
  $this->assertSame('LUNAS',$this->tax->fresh()->payment_status);
  $this->assertSame('2026-08-15',$this->tax->fresh()->tanggal_bayar->format('Y-m-d'));
  $this->assertDatabaseHas('payment_ledgers',['source'=>'BAPENDA_SYNC']);
 }
 public function test_submission_and_mutasi(): void {
  $this->post('/pengajuan',['type'=>'MUTASI','nop'=>$this->tax->nop,'nama_pemohon'=>'Budi','data'=>['nama_baru'=>'Budi Baru']])
   ->assertRedirect()->assertSessionHas('success');
  $s=Submission::first(); $this->assertNotNull($s);
  $this->actingAs($this->admin)->post("/pengajuan-masuk/{$s->id}",['status'=>'SELESAI'])->assertRedirect();
  $this->assertSame('Budi Baru',$this->tax->fresh()->nama_wp);
 }
 public function test_submission_pecah_sppt(): void {
  $bidang=[['nama_wp'=>'Budi','alamat'=>'Jl A','luas_tanah'=>100,'luas_bangunan'=>40],
           ['nama_wp'=>'Ani','alamat'=>'Jl A','luas_tanah'=>80,'luas_bangunan'=>0]];
  $this->post('/pengajuan',['type'=>'PECAH','nop'=>$this->tax->nop,'nama_pemohon'=>'Budi',
   'data'=>['dasar'=>'WARIS','bidang'=>$bidang]])->assertRedirect()->assertSessionHas('success');
  $s=Submission::where('type','PECAH')->first(); $this->assertNotNull($s);
  $this->assertStringStartsWith('PECAH-',$s->code);
  $this->assertSame('WARIS',$s->data['dasar']); $this->assertCount(2,$s->data['bidang']);
  // Satu bidang saja / tanpa NOP / dasar tidak sah ditolak.
  $this->post('/pengajuan',['type'=>'PECAH','nop'=>$this->tax->nop,'nama_pemohon'=>'Budi',
   'data'=>['dasar'=>'WARIS','bidang'=>[$bidang[0]]]])->assertSessionHasErrors('data.bidang');
  $this->post('/pengajuan',['type'=>'PECAH','nama_pemohon'=>'Budi',
   'data'=>['dasar'=>'WARIS','bidang'=>$bidang]])->assertSessionHasErrors('nop');
  $this->post('/pengajuan',['type'=>'PECAH','nop'=>$this->tax->nop,'nama_pemohon'=>'Budi',
   'data'=>['dasar'=>'LAIN','bidang'=>$bidang]])->assertSessionHasErrors('data.dasar');
  $this->assertSame(1,Submission::where('type','PECAH')->count());
 }
 public function test_gis_private_and_upload(): void {
  $this->get('/api-peta/wp')->assertRedirect('/login');
  $geo=json_encode(['type'=>'FeatureCollection','features'=>[['type'=>'Feature','geometry'=>null,'properties'=>['nop'=>'x']]]]);
  $this->actingAs($this->admin)->post('/peta/upload',['file'=>UploadedFile::fake()->createWithContent('wp.json',$geo)])->assertRedirect();
  $this->actingAs($this->penarik)->get('/api-peta/wp')->assertOk()->assertSee('FeatureCollection');
 }
 public function test_archive_upload_download(): void {
  Storage::fake('local');
  $this->actingAs($this->admin)->post('/arsip',['file'=>UploadedFile::fake()->create('sppt.pdf',10,'application/pdf'),'nop'=>$this->tax->nop,'tahun'=>2026])->assertRedirect();
  $a=ArchiveFile::first(); $this->assertNotNull($a);
  $this->actingAs($this->penarik)->get("/arsip/{$a->id}/unduh")->assertOk();
 }
 public function test_transfer_flow(): void {
  $this->actingAs($this->penarik)->post('/transfer',['tax_data_id'=>$this->tax->id,'receiver_id'=>$this->penarik2->id])->assertRedirect();
  $t=TransferRequest::first();
  $this->actingAs($this->penarik2)->post("/transfer/{$t->id}/respons",['status'=>'ACCEPTED'])->assertRedirect();
  $this->assertSame($this->penarik2->id,$this->tax->fresh()->penarik_id);
 }
 public function test_mobile_login_list_status_idempotent_conflict(): void {
  $login=$this->postJson('/api/mobile/auth/login',['username'=>'petugas','password'=>'password12345'])->assertOk()->assertJson(['success'=>true]);
  $token=$login->json('magicToken'); $h=['Authorization'=>"Bearer $token"];
  $this->withHeaders($h)->getJson('/api/mobile/officer/taxpayers?tahun=2026')->assertOk()->assertJsonPath('data.0.namaWp','Budi');
  $payload=['taxId'=>$this->tax->id,'status'=>'LUNAS','clientOpId'=>'op-1','baseStatus'=>'BELUM_LUNAS'];
  $this->withHeaders($h)->postJson('/api/mobile/officer/taxpayers/status',$payload)->assertOk();
  $this->withHeaders($h)->postJson('/api/mobile/officer/taxpayers/status',$payload)->assertOk()->assertJson(['duplicate'=>true]);
  $this->assertSame(1,\App\Models\PaymentLedger::where('source','MOBILE')->count());
  // antrean basi menurunkan LUNAS dari Bapenda -> konflik
  $this->withHeaders($h)->postJson('/api/mobile/officer/taxpayers/status',
   ['taxId'=>$this->tax->id,'status'=>'BELUM_LUNAS','clientOpId'=>'op-2','baseStatus'=>'BELUM_LUNAS'])->assertStatus(409);
  $this->assertSame('LUNAS',$this->tax->fresh()->payment_status);
  $this->assertTrue(AuditLog::where('action','UPDATE_STATUS_MOBILE')->exists());
 }
 public function test_xlsx_import_no_downgrade(): void {
  $this->tax->update(['payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $path=$this->makeXlsx([['nop','nama_wp','alamat_objek','ketetapan','tahun','payment_status'],
   [$this->tax->nop,'Budi','Jl A','120000','2026','BELUM_LUNAS'],
   ['35.17.040.019.006-0094.0','Sari','Jl B','80000','2026','BELUM_LUNAS']]);
  $file=new UploadedFile($path,'dhkp.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',null,true);
  $this->actingAs($this->admin)->post('/data-pajak-import',['file'=>$file])->assertRedirect();
  $this->assertSame('LUNAS',$this->tax->fresh()->payment_status);
  $this->assertDatabaseHas('tax_data',['nama_wp'=>'Sari']);
 }
 private function makeXlsx(array $rows): string {
  $shared=[]; $sheetRows='';
  foreach ($rows as $ri=>$row) { $cells='';
   foreach ($row as $ci=>$val) { $shared[]=$val; $col=chr(65+$ci); $cells.='<c r="'.$col.($ri+1).'" t="s"><v>'.(count($shared)-1).'</v></c>'; }
   $sheetRows.='<row r="'.($ri+1).'">'.$cells.'</row>'; }
  $ss='<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
   .implode('',array_map(fn($s)=>'<si><t>'.htmlspecialchars($s).'</t></si>',$shared)).'</sst>';
  $sheet='<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>';
  $path=tempnam(sys_get_temp_dir(),'xlsx'); $zip=new \ZipArchive(); $zip->open($path,\ZipArchive::OVERWRITE);
  $zip->addFromString('xl/sharedStrings.xml',$ss); $zip->addFromString('xl/worksheets/sheet1.xml',$sheet); $zip->close();
  return $path;
 }
}
