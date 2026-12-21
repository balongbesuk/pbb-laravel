<?php
namespace Tests\Feature;
use App\Models\{ArchiveFile,User,VillageConfig};
use App\Services\SimplePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
class SpptBulkInstallTest extends TestCase {
 use RefreshDatabase;
 private function sppt(string $nop,string $nama,int $nominal): string {
  return SimplePdf::text([
   ['text'=>'SURAT PEMBERITAHUAN PAJAK TERUTANG TAHUN 2026'],
   ['text'=>"NOP : $nop"],
   ['text'=>"ALAMAT OP : DUSUN KRAJAN NAMA WP : $nama"],
   ['text'=>'BLOK 1 RT.001 RW.002 ALAMAT : DUSUN KRAJAN'],
   ['text'=>'DESA : CONTOH BLOK 1 RT.001 RW.002'],
   ['text'=>'PBB YANG HARUS DIBAYAR'],
   ['text'=>': '.number_format($nominal,0,',',',')],
   ['text'=>"Nama WP : $nama"],
   ['text'=>'Alamat Objek : DUSUN KRAJAN'],
   ['text'=>'PBB-P2 yang harus dibayar : Rp '.number_format($nominal,0,',','.')],
  ]);
 }
 public function test_sppt_parse_full_draft_and_confirm(): void {
  Storage::fake('local');
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026]);
  $admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $pdf=$this->sppt('35.17.040.019.006-0093.0','BUDI CONTOH',54321);
  $this->actingAs($admin)->post('/arsip',['file'=>UploadedFile::fake()->createWithContent('sppt.pdf',$pdf)])->assertRedirect();
  $a=ArchiveFile::first();
  $this->assertSame('BUDI CONTOH',$a->detected_nama);
  $this->assertStringContainsString('KRAJAN',$a->detected_alamat);
  $this->assertSame(54321,$a->detected_nominal);
  $this->assertNull($a->nama_wp); // draf, belum diterapkan
  $this->actingAs($admin)->post("/arsip/{$a->id}/konfirmasi",
   ['nop'=>$a->detected_nop,'tahun'=>2026,'nama'=>'BUDI CONTOH','alamat'=>$a->detected_alamat,'nominal'=>54321])
   ->assertSessionHas('success');
  $a=$a->fresh(); $this->assertSame('BUDI CONTOH',$a->nama_wp); $this->assertSame(54321,$a->nominal);
 }
 public function test_bulk_pdf_zip_dedupe(): void {
  Storage::fake('local');
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026]);
  $admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $one=$this->sppt('35.17.040.019.006-0093.0','SATU',10000);
  $two=$this->sppt('35.17.040.019.006-0094.0','DUA',20000);
  $zipPath=tempnam(sys_get_temp_dir(),'zip'); $zip=new \ZipArchive(); $zip->open($zipPath,\ZipArchive::OVERWRITE);
  $zip->addFromString('a.pdf',$one); $zip->addFromString('sub/b.pdf',$two);
  $zip->addFromString('jahat.txt','bukan pdf'); $zip->close();
  $this->actingAs($admin)->post('/arsip-massal',['files'=>[
   new UploadedFile($zipPath,'arsip.zip','application/zip',null,true),
   UploadedFile::fake()->createWithContent('satu-lagi.pdf',$one), // duplikat isi
  ]])->assertSessionHas('success');
  $this->assertSame(2,ArchiveFile::count());
  $this->assertSame(2,ArchiveFile::where('scan_status','TEXT_EXTRACTED')->count());
  $this->assertSame(30000,(int)ArchiveFile::sum('detected_nominal'));
 }
 public function test_install_wizard_once(): void {
  $this->get('/')->assertRedirect('/install');
  $this->get('/install')->assertOk();
  $this->post('/install',['nama_desa'=>'Contoh','kecamatan'=>'Diwek','kabupaten'=>'Jombang',
   'tahun_pajak'=>2026,'name'=>'Admin Desa','username'=>'admin',
   'password'=>'password-admin-123','password_confirmation'=>'password-admin-123'])
   ->assertRedirect('/dashboard');
  $this->assertDatabaseHas('users',['username'=>'admin','role'=>'ADMIN']);
  $this->assertSame('Contoh',VillageConfig::current()->nama_desa);
  auth()->logout();
  $this->get('/install')->assertRedirect('/login'); // wizard mati sesudah install
  $this->post('/install',['nama_desa'=>'X','tahun_pajak'=>2026,'name'=>'Y','username'=>'y2',
   'password'=>'password-admin-123','password_confirmation'=>'password-admin-123'])->assertNotFound();
 }
}
