<?php
namespace Tests\Feature;
use App\Models\{TaxData,User,VillageConfig};
use App\Services\{BackupService,PublicHttpsUrl};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;
/** Putaran akhir: composer PHP lock, tanda tangan PDF kwitansi, restore ZIP
 *  file privat utuh, favicon SVG, audit keamanan (header/SSRF). */
class FinalAuditTest extends TestCase {
 use DatabaseMigrations;
 private User $admin,$petugas;
 private const PNG='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=';
 protected function setUp(): void { parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Balongbesuk','tahun_pajak'=>2026,'show_receipt_public'=>true]);
  $this->admin=User::factory()->create(['username'=>'admin','role'=>'ADMIN']);
  $this->petugas=User::factory()->create(['username'=>'petugas','role'=>'PENARIK','name'=>'Petugas Uji']);
 }
 private function taxLunas(): TaxData {
  return TaxData::create(['nop'=>'35.17.118.001.001-0001.0','nama_wp'=>'WP Uji',
   'alamat_objek'=>'Krajan','ketetapan'=>100000,'pembayaran'=>100000,'sisa_tagihan'=>0,
   'tahun'=>2026,'dusun'=>'Krajan','rt'=>'001','rw'=>'001','payment_status'=>'LUNAS',
   'penarik_id'=>$this->petugas->id,'tanggal_bayar'=>'2026-02-01']);
 }

 public function test_composer_php_lock_selaras(): void {
  $json=json_decode(file_get_contents(base_path('composer.json')),true);
  $lock=json_decode(file_get_contents(base_path('composer.lock')),true);
  $this->assertSame('^8.4.1',$json['require']['php']);
  $this->assertSame('^8.4.1',$lock['platform']['php']);
 }

 public function test_kwitansi_pdf_menyematkan_tanda_tangan(): void {
  Storage::fake('local');
  $tax=$this->taxLunas();
  // tanpa tanda tangan: PDF tetap terbit, tanpa gambar
  $r=$this->actingAs($this->admin)->get('/kwitansi/'.$tax->id.'/pdf')->assertOk();
  $this->assertStringStartsWith('%PDF',$r->getContent());
  $this->assertStringNotContainsString('/Subtype /Image',$r->getContent());
  // dengan tanda tangan PNG: gambar tersemat + nama petugas tercetak
  $im=imagecreatetruecolor(120,40); imagefill($im,0,0,imagecolorallocate($im,255,255,255));
  imageline($im,5,35,115,5,imagecolorallocate($im,10,31,51));
  ob_start(); imagepng($im); $pngBytes=ob_get_clean(); imagedestroy($im);
  Storage::disk('local')->put('profil/'.$this->petugas->id.'/ttd.png',$pngBytes);
  $this->petugas->update(['signature_path'=>'profil/'.$this->petugas->id.'/ttd.png']);
  $r=$this->actingAs($this->admin)->get('/kwitansi/'.$tax->id.'/pdf')->assertOk();
  $this->assertStringContainsString('/Subtype /Image',$r->getContent());
  $this->assertStringContainsString('/DCTDecode',$r->getContent());
  $this->assertStringContainsString('Petugas Penarik',$r->getContent());
  $this->assertStringContainsString('Petugas Uji',$r->getContent());
  // warga tanpa PIN tetap ditolak walau ada tanda tangan
  auth()->logout(); session()->flush();
  $this->get('/kwitansi/'.$tax->id.'/pdf')->assertUnauthorized();
 }

 public function test_restore_zip_memulihkan_database_dan_file_privat(): void {
  Storage::fake('local');
  Storage::disk('local')->put('arsip/esppt.pdf','%PDF-ARSIP-ASLI');
  Storage::disk('local')->put('profil/2/ttd.png',base64_decode(self::PNG));
  Storage::disk('local')->put('pbb-next/maps/wp.json','{"type":"FeatureCollection"}');
  $dir=sys_get_temp_dir().'/pbb-final-'.uniqid(); mkdir($dir,0775,true);
  config(['backup.directory'=>$dir.'/safety']);
  $svc=app(BackupService::class);
  $backup=$svc->create($dir);
  $zip=new ZipArchive(); $this->assertTrue($zip->open($backup['path'])===true);
  $manifest=json_decode($zip->getFromName('MANIFEST.json'),true); $zip->close();
  $this->assertSame(hash('sha256','%PDF-ARSIP-ASLI'),$manifest['files']['storage/arsip/esppt.pdf']);
  // rusak/hapus file privat sesudah backup
  Storage::disk('local')->put('arsip/esppt.pdf','RUSAK');
  Storage::disk('local')->delete('profil/2/ttd.png');
  $target=$dir.'/target.sqlite';
  config(['database.connections.sqlite.database'=>$target]);
  $r=$svc->restore($backup['path']);
  $this->assertSame(3,$r['files']);
  $this->assertSame('%PDF-ARSIP-ASLI',Storage::disk('local')->get('arsip/esppt.pdf'));
  Storage::disk('local')->assertExists('profil/2/ttd.png');
  $this->assertSame('{"type":"FeatureCollection"}',Storage::disk('local')->get('pbb-next/maps/wp.json'));
  $this->assertStringStartsWith('SQLite format 3',file_get_contents($target));
  $this->assertNotEmpty(glob($dir.'/safety/backup-pbb-*.zip'),'backup keselamatan harus dibuat');
 }

 public function test_restore_menolak_traversal_dan_checksum_rusak(): void {
  Storage::fake('local');
  $dir=sys_get_temp_dir().'/pbb-final-'.uniqid(); mkdir($dir,0775,true);
  config(['backup.directory'=>$dir.'/safety']);
  $svc=app(BackupService::class);
  $backup=$svc->create($dir);
  $zip=new ZipArchive(); $zip->open($backup['path']);
  $db=$zip->getFromName('database.sqlite'); $zip->close();
  // traversal
  $jahat=$dir.'/jahat.zip'; $z=new ZipArchive(); $z->open($jahat,ZipArchive::CREATE|ZipArchive::OVERWRITE);
  $z->addFromString('database.sqlite',$db);
  $z->addFromString('storage/../evil.txt','jahat'); $z->close();
  try { $svc->restore($jahat); $this->fail('traversal harus ditolak'); }
  catch (\RuntimeException $e) { $this->assertStringContainsString('ditolak',$e->getMessage()); }
  $this->assertFileDoesNotExist(dirname(Storage::disk('local')->path('')).'/evil.txt');
  // checksum manifest tidak cocok
  $rusak=$dir.'/rusak.zip'; $z=new ZipArchive(); $z->open($rusak,ZipArchive::CREATE|ZipArchive::OVERWRITE);
  $z->addFromString('database.sqlite',$db);
  $z->addFromString('MANIFEST.json',json_encode(['database_sha256'=>str_repeat('0',64)])); $z->close();
  try { $svc->restore($rusak); $this->fail('checksum rusak harus ditolak'); }
  catch (\RuntimeException $e) { $this->assertStringContainsString('Checksum',$e->getMessage()); }
 }

 public function test_favicon_svg_dan_header_keamanan(): void {
  $this->assertFileExists(public_path('favicon.svg'));
  $this->assertStringContainsString('<svg',file_get_contents(public_path('favicon.svg')));
  $this->assertFileDoesNotExist(public_path('favicon.ico'));
  $this->assertStringContainsString('/favicon.svg',file_get_contents(resource_path('views/app.blade.php')));
  $this->assertStringContainsString('/favicon.svg',file_get_contents(public_path('sw.js')));
  $this->get('/login')->assertOk()
   ->assertHeader('X-Content-Type-Options','nosniff')
   ->assertHeader('X-Frame-Options','SAMEORIGIN')
   ->assertHeader('Referrer-Policy','same-origin');
 }

 public function test_url_keluar_anti_ssrf(): void {
  $this->assertFalse(PublicHttpsUrl::ok('http://bapenda.jombangkab.go.id/'));
  $this->assertFalse(PublicHttpsUrl::ok('https://127.0.0.1/admin'));
  $this->assertFalse(PublicHttpsUrl::ok('https://10.0.0.5/'));
  $this->assertFalse(PublicHttpsUrl::ok('https://192.168.1.1/'));
  $this->assertFalse(PublicHttpsUrl::ok('https://localhost/'));
  $this->assertFalse(PublicHttpsUrl::ok('https://server.internal/'));
  $this->assertTrue(PublicHttpsUrl::ok('https://bapenda.jombangkab.go.id/cek-bayar'));
  // pengaturan admin menolak URL Bapenda privat
  $this->actingAs($this->admin)->post('/pengaturan',[
   'nama_desa'=>'Balongbesuk','tahun_pajak'=>2026,'jatuh_tempo'=>'31 Agustus',
   'admin_fee'=>0,'bapenda_url'=>'https://127.0.0.1/cek'])->assertSessionHasErrors('bapenda_url');
 }
}
