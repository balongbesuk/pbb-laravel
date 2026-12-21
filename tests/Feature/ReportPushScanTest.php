<?php
namespace Tests\Feature;
use App\Models\{ArchiveFile,PushSubscription,TaxData,User,VillageConfig};
use App\Services\{ArchivePdfParser,SimplePdf,XlsxReader};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportPushScanTest extends TestCase {
 use RefreshDatabase;
 private User $admin; private User $penarik; private User $pengguna; private TaxData $tax;
 protected function setUp(): void {
  parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','kecamatan'=>'Kec','kabupaten'=>'Kab','tahun_pajak'=>2026]);
  $this->admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $this->penarik=User::create(['name'=>'Petugas','username'=>'petugas','password'=>'password12345','role'=>'PENARIK','must_change_password'=>false]);
  $this->pengguna=User::create(['name'=>'Lihat','username'=>'lihat','password'=>'password12345','role'=>'PENGGUNA','must_change_password'=>false]);
  $this->tax=TaxData::create(['nop'=>'35.17.040.019.006-0093.0','nama_wp'=>'Budi','alamat_objek'=>'Jl A',
   'ketetapan'=>100000,'pembayaran'=>100000,'sisa_tagihan'=>0,'tahun'=>2026,'dusun'=>'Krajan',
   'payment_status'=>'LUNAS','tanggal_bayar'=>'2026-08-15','penarik_id'=>$this->penarik->id]);
  TaxData::create(['nop'=>'35.17.040.019.006-0094.0','nama_wp'=>'Sari','alamat_objek'=>'Jl B',
   'ketetapan'=>80000,'sisa_tagihan'=>80000,'tahun'=>2026,'dusun'=>'Krajan','payment_status'=>'BELUM_LUNAS']);
 }
 public function test_report_xlsx_and_pdf(): void {
  $this->actingAs($this->pengguna)->get('/laporan')->assertForbidden();
  $this->actingAs($this->penarik)->get('/laporan')->assertOk();
  $xlsx=$this->actingAs($this->admin)->get('/laporan/excel?tahun=2026')->assertOk()
   ->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
  $tmp=tempnam(sys_get_temp_dir(),'xlsx'); file_put_contents($tmp,$xlsx->getContent());
  $rows=XlsxReader::rows($tmp);
  $this->assertSame('NOP',$rows[0][0]);
  $this->assertSame('Budi',$rows[1][1]);
  $pdf=$this->actingAs($this->admin)->get('/laporan/pdf?tahun=2026')->assertOk()
   ->assertHeader('Content-Type','application/pdf');
  $this->assertStringStartsWith('%PDF',$pdf->getContent());
  $this->assertStringContainsString('%%EOF',$pdf->getContent());
 }
 public function test_receipt_pdf_requires_pin_or_login(): void {
  $this->get("/kwitansi/{$this->tax->id}/pdf")->assertUnauthorized();
  $r=$this->actingAs($this->penarik)->get("/kwitansi/{$this->tax->id}/pdf")->assertOk()
   ->assertHeader('Content-Type','application/pdf');
  $this->assertStringStartsWith('%PDF',$r->getContent());
  $this->assertStringContainsString('BUKTI PEMBAYARAN PBB',$r->getContent());
 }
 public function test_gis_data_enriched_with_status(): void {
  $geo=json_encode(['type'=>'FeatureCollection','features'=>[[
   'type'=>'Feature','geometry'=>['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.21,-7.5],[112.21,-7.51],[112.2,-7.5]]]],
   'properties'=>['name'=>'Budi','fullNop'=>'351704001900600930']]]]);
  $this->actingAs($this->admin)->post('/peta/upload',['file'=>UploadedFile::fake()->createWithContent('wp.json',$geo)])->assertRedirect();
  $this->actingAs($this->penarik)->get('/api-peta/wp')->assertOk()
   ->assertJsonPath('features.0.properties.payment_status','LUNAS');
  $this->actingAs($this->pengguna)->get('/api-peta/wp')->assertForbidden();
 }
 public function test_push_subscribe_unsubscribe_and_unconfigured_test(): void {
  $payload=['endpoint'=>'https://push.example.com/sub/abc','keys'=>['p256dh'=>'kunci-publik','auth'=>'rahasia-auth']];
  $this->actingAs($this->penarik)->postJson('/notifikasi/langganan',$payload)->assertOk();
  $this->assertDatabaseHas('push_subscriptions',['user_id'=>$this->penarik->id,'endpoint'=>$payload['endpoint']]);
  $this->actingAs($this->penarik)->postJson('/notifikasi/langganan',
   ['endpoint'=>'http://jahat.example.com/x','keys'=>['p256dh'=>'a','auth'=>'b']])->assertStatus(422);
  $this->actingAs($this->penarik)->deleteJson('/notifikasi/langganan',['endpoint'=>$payload['endpoint']])->assertOk();
  $this->assertSame(0,PushSubscription::count());
  config(['services.vapid.public_key'=>null,'services.vapid.private_key'=>null]);
  $this->actingAs($this->penarik)->post('/notifikasi/uji')->assertStatus(422);
 }
 public function test_parse_pdf_text_and_image_has_no_text_layer(): void {
  Storage::fake('local');
  $pdf=SimplePdf::text([['text'=>'SPPT PBB Tahun Pajak 2026'],['text'=>'NOP 35.17.040.019.006-0093.0 Budi']]);
  $file=UploadedFile::fake()->createWithContent('sppt.pdf',$pdf);
  $this->actingAs($this->admin)->post('/arsip',['file'=>$file])->assertRedirect();
  $a=ArchiveFile::first();
  $this->assertSame('TEXT_EXTRACTED',$a->scan_status);
  $this->assertSame('35.17.040.019.006-0093.0',$a->detected_nop);
  $this->assertNull($a->nop); // deteksi hanya draf pratinjau sampai admin mengonfirmasi
  $this->assertSame('PENDING',$a->review_status);
  $this->assertSame(2026,$a->detected_tahun);
  // foto tanpa lapisan teks -> NO_TEXT_LAYER, tidak ditebak
  $img=UploadedFile::fake()->image('foto.jpg',10,10);
  $this->actingAs($this->admin)->post('/arsip',['file'=>$img])->assertRedirect();
  $this->assertSame('NO_TEXT_LAYER',ArchiveFile::latest('id')->first()->scan_status);
  $this->assertSame('35.17.040.019.006-0093.0',ArchivePdfParser::detectNop('NOP 351704001900600930'));
 }
 public function test_pdf_parser_hex_tj_kerning_and_octal(): void {
  $hex=bin2hex('NOP 351704001900600930');
  $content="BT [<{$hex}>] TJ ET\n"
   ."BT [(Tahun) -250 (Pajak) -250 (2026)] TJ ET\n"
   ."BT (SPPT\\040PBB) Tj ET";
  $pdf="%PDF-1.4\n1 0 obj\n<< /Length ".strlen($content)." >>\nstream\n{$content}\nendstream\nendobj\n%%EOF";
  $tmp=tempnam(sys_get_temp_dir(),'pdf'); file_put_contents($tmp,$pdf);
  $r=ArchivePdfParser::parse($tmp,'application/pdf'); unlink($tmp);
  $this->assertSame('TEXT_EXTRACTED',$r['status']);
  $this->assertSame('35.17.040.019.006-0093.0',$r['nop']);
  $this->assertSame(2026,$r['tahun']);
  $this->assertStringContainsString('Tahun Pajak 2026',$r['text']);
  $this->assertStringContainsString('SPPT PBB',$r['text']);
  $this->assertSame('35.17.040.019.006-0093.0',
   ArchivePdfParser::detectNop('NOP : 35 17 040 019 006 0093 0'));
  $this->assertNull(ArchivePdfParser::detectNop('angka 12345678901234567 saja'));
 }
}
