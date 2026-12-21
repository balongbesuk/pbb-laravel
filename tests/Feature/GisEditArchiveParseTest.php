<?php
namespace Tests\Feature;
use App\Models\{ArchiveFile,AuditLog,TaxData,User,VillageConfig};
use App\Services\SimplePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GisEditArchiveParseTest extends TestCase {
 use RefreshDatabase;
 private User $admin; private User $penarik; private User $pengguna;
 protected function setUp(): void {
  parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026]);
  $this->admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $this->penarik=User::create(['name'=>'Petugas','username'=>'petugas','password'=>'password12345','role'=>'PENARIK','must_change_password'=>false]);
  $this->pengguna=User::create(['name'=>'Lihat','username'=>'lihat','password'=>'password12345','role'=>'PENGGUNA','must_change_password'=>false]);
  TaxData::create(['nop'=>'35.17.040.019.006-0093.0','nama_wp'=>'Budi','alamat_objek'=>'Jl A','ketetapan'=>100000,
   'sisa_tagihan'=>100000,'tahun'=>2026,'payment_status'=>'BELUM_LUNAS','penarik_id'=>$this->penarik->id]);
 }
 private function uploadMap(): void {
  $geo=json_encode(['type'=>'FeatureCollection','features'=>[[
   'type'=>'Feature',
   'geometry'=>['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.21,-7.5],[112.21,-7.51],[112.2,-7.5]]]],
   'properties'=>['name'=>'Budi','fullNop'=>'351704001900600930']]]]);
  $this->actingAs($this->admin)->post('/peta/upload',
   ['file'=>UploadedFile::fake()->createWithContent('wp.json',$geo)])->assertRedirect();
 }
 public function test_gis_polygon_edit_admin_only_validated_and_backed_up(): void {
  Storage::fake('local'); $this->uploadMap();
  $geometry=['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.22,-7.5],[112.22,-7.52],[112.2,-7.5]]]];
  $payload=['index'=>0,'expected_nop'=>'351704001900600930','geometry'=>$geometry];
  // petugas & pengguna tidak boleh mengedit
  $this->actingAs($this->penarik)->put('/peta/poligon',$payload)->assertForbidden();
  $this->actingAs($this->pengguna)->put('/peta/poligon',$payload)->assertForbidden();
  // geometri tidak tertutup ditolak, file tidak berubah
  $bad=['index'=>0,'geometry'=>['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.22,-7.5],[112.22,-7.52],[112.21,-7.51]]]]];
  $this->actingAs($this->admin)->put('/peta/poligon',$bad)->assertSessionHas('error');
  // NOP tidak cocok (bidang berubah) ditolak
  $this->actingAs($this->admin)->put('/peta/poligon',
   ['index'=>0,'expected_nop'=>'351704001900600940','geometry'=>$geometry])->assertSessionHas('error');
  // edit sah tersimpan + cadangan + audit
  $this->actingAs($this->admin)->put('/peta/poligon',$payload)->assertSessionHas('success');
  $saved=json_decode(Storage::disk('local')->get('pbb-next/maps/wp.json'),true);
  $this->assertSame(112.22,$saved['features'][0]['geometry']['coordinates'][0][1][0]);
  $this->assertArrayNotHasKey('payment_status',$saved['features'][0]['properties']);
  $backups=array_filter(Storage::disk('local')->allFiles('pbb-next/maps'),
   fn($f)=>str_contains($f,'wp.json.bak-'));
  $this->assertNotEmpty($backups);
  $this->assertDatabaseHas('audit_logs',['action'=>'GIS_EDIT']);
 }
 public function test_archive_detection_is_draft_until_confirmed(): void {
  Storage::fake('local');
  $pdf=SimplePdf::text([['text'=>'SPPT PBB Tahun Pajak 2026'],['text'=>'NOP 35.17.040.019.006-0093.0 Budi']]);
  $this->actingAs($this->admin)->post('/arsip',
   ['file'=>UploadedFile::fake()->createWithContent('sppt.pdf',$pdf)])->assertRedirect();
  $a=ArchiveFile::first();
  // deteksi hanya draf: belum diterapkan ke arsip
  $this->assertSame('35.17.040.019.006-0093.0',$a->detected_nop);
  $this->assertNull($a->nop); $this->assertNull($a->tahun);
  $this->assertSame('PENDING',$a->review_status);
  // petugas tidak boleh konfirmasi
  $this->actingAs($this->penarik)->post("/arsip/{$a->id}/konfirmasi",
   ['nop'=>'351704001900600930','tahun'=>2026])->assertForbidden();
  // NOP bukan 18 digit ditolak
  $this->actingAs($this->admin)->post("/arsip/{$a->id}/konfirmasi",
   ['nop'=>'123','tahun'=>2026])->assertSessionHas('error');
  $this->assertNull($a->fresh()->nop);
  // koreksi admin tersimpan ternormalisasi
  $this->actingAs($this->admin)->post("/arsip/{$a->id}/konfirmasi",
   ['nop'=>'351704001900600930','tahun'=>2026])->assertSessionHas('success');
  $a=$a->fresh();
  $this->assertSame('35.17.040.019.006-0093.0',$a->nop);
  $this->assertSame(2026,$a->tahun);
  $this->assertSame('CONFIRMED',$a->review_status);
  $this->assertSame($this->admin->id,$a->reviewed_by);
  $this->assertDatabaseHas('audit_logs',['action'=>'ARCHIVE_CONFIRM']);
 }
 public function test_photo_without_text_layer_fails_honestly_and_never_guesses(): void {
  Storage::fake('local');
  $this->actingAs($this->admin)->post('/arsip',
   ['file'=>UploadedFile::fake()->image('foto.jpg',10,10)])->assertRedirect();
  $a=ArchiveFile::first();
  // foto tanpa lapisan teks: jujur gagal, tidak ditebak, deteksi kosong
  $this->assertSame('NO_TEXT_LAYER',$a->scan_status);
  $this->assertNull($a->detected_nop); $this->assertNull($a->detected_tahun);
  $this->assertNull($a->nop); $this->assertNull($a->extracted_text);
  // jalur OCR sudah tidak ada
  $this->actingAs($this->admin)->post("/arsip/{$a->id}/ocr")->assertNotFound();
  // PDF hasil pindai (tanpa operator teks) juga NO_TEXT_LAYER
  $scan="%PDF-1.4\n1 0 obj\n<< /Type /XObject /Subtype /Image /Width 1 /Height 1 >>\nstream\n\x00\nendstream\nendobj\n%%EOF";
  $this->actingAs($this->admin)->post('/arsip',
   ['file'=>UploadedFile::fake()->createWithContent('pindai.pdf',$scan)])->assertRedirect();
  $this->assertSame('NO_TEXT_LAYER',ArchiveFile::latest('id')->first()->scan_status);
  // parse ulang foto tetap jujur gagal
  $this->actingAs($this->admin)->post("/arsip/{$a->id}/pindai-ulang")->assertSessionHas('error');
  $this->assertSame('NO_TEXT_LAYER',$a->fresh()->scan_status);
  // jalur manual tetap bisa: koreksi pratinjau oleh admin
  $this->actingAs($this->admin)->post("/arsip/{$a->id}/konfirmasi",
   ['nop'=>'35.17.040.019.006-0093.0','tahun'=>2026])->assertSessionHas('success');
  $this->assertSame('CONFIRMED',$a->fresh()->review_status);
 }
}
