<?php
namespace Tests\Feature;
use App\Models\PaymentLedger;
use App\Models\TaxData;
use App\Models\User;
use App\Models\VillageConfig;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
class PbbCoreTest extends TestCase {
 use DatabaseMigrations;
 private User $admin,$petugas,$pengguna; private TaxData $tax;
 protected function setUp(): void { parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Balongbesuk','tahun_pajak'=>2026,'show_nominal_pajak'=>true]);
  $this->admin=User::factory()->create(['username'=>'admin','role'=>'ADMIN']);
  $this->petugas=User::factory()->create(['username'=>'petugas','role'=>'PENARIK']);
  $this->pengguna=User::factory()->create(['username'=>'pengguna','role'=>'PENGGUNA']);
  $this->tax=TaxData::create(['nop'=>'35.17.118.001.001-0001.0','nama_wp'=>'Budi Santoso','alamat_objek'=>'Krajan','ketetapan'=>100000,'sisa_tagihan'=>100000,'tahun'=>2026,'dusun'=>'Krajan','payment_status'=>'BELUM_LUNAS','penarik_id'=>$this->petugas->id]);
 }
 public function test_portal_masks_and_pin_opens_receipt(): void {
  $this->post('/cek',['q'=>'Budi'])->assertRedirect()->assertSessionHas('results',fn($r)=>$r[0]['nop']==='35.17.XXX.XXX-XXXX.X' && $r[0]['nama_wp']==='Budi S.');
  $this->tax->update(['payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $this->get('/kwitansi/'.$this->tax->id)->assertUnauthorized();
  $this->post('/cek/pin',['id'=>$this->tax->id,'pin'=>'9999'])->assertSessionHasErrors('pin');
  $this->post('/cek/pin',['id'=>$this->tax->id,'pin'=>'0001'])->assertRedirect('/kwitansi/'.$this->tax->id);
  $this->withSession(['pin_verified'=>[$this->tax->id=>true]])->get('/kwitansi/'.$this->tax->id)->assertOk();
 }
 public function test_turnstile_required_when_configured(): void {
  config(['services.turnstile.secret_key'=>'secret','services.turnstile.site_key'=>'site']);
  Http::fake(['*siteverify*'=>Http::sequence()->push(['success'=>false])->push(['success'=>true])]);
  $this->post('/cek',['q'=>'Budi','cf-turnstile-response'=>'bad'])->assertSessionHas('message','Verifikasi Turnstile diperlukan.');
  $this->post('/cek',['q'=>'Budi','cf-turnstile-response'=>'good'])->assertSessionHas('results');
 }
 public function test_turnstile_partial_config_fails_closed(): void {
  // Satu kunci saja = salah konfigurasi: pencarian ditolak, bukan lolos diam-diam.
  config(['services.turnstile.secret_key'=>'','services.turnstile.site_key'=>'site']);
  $this->post('/cek',['q'=>'Budi','cf-turnstile-response'=>'good'])
   ->assertSessionHas('message','Verifikasi Turnstile diperlukan.');
  config(['services.turnstile.secret_key'=>'secret','services.turnstile.site_key'=>'']);
  $this->post('/cek',['q'=>'Budi','cf-turnstile-response'=>'good'])
   ->assertSessionHas('message','Verifikasi Turnstile diperlukan.');
  // Tanpa kunci sama sekali portal tetap jalan (mode lokal).
  config(['services.turnstile.secret_key'=>'','services.turnstile.site_key'=>'']);
  $this->post('/cek',['q'=>'Budi'])->assertSessionHas('results');
 }
 public function test_roles_and_payment_ledger(): void {
  $this->actingAs($this->pengguna)->post('/data-pajak/'.$this->tax->id.'/pembayaran',['payment_status'=>'LUNAS'])->assertForbidden();
  $other=TaxData::create(['nop'=>'35.17.118.001.001-0002.0','nama_wp'=>'Lain','alamat_objek'=>'X','ketetapan'=>50000,'sisa_tagihan'=>50000,'tahun'=>2026]);
  $this->actingAs($this->petugas)->post('/data-pajak/'.$other->id.'/pembayaran',['payment_status'=>'LUNAS'])->assertForbidden();
  $this->actingAs($this->petugas)->post('/data-pajak/'.$this->tax->id.'/pembayaran',['payment_status'=>'LUNAS','tempat_bayar'=>'Desa'])->assertRedirect();
  $this->assertSame('LUNAS',$this->tax->fresh()->payment_status);
  $this->assertDatabaseHas('payment_ledgers',['tax_data_id'=>$this->tax->id,'to_status'=>'LUNAS','actor_id'=>$this->petugas->id,'source'=>'MANUAL']);
 }
 public function test_admin_users_no_hash_and_must_change(): void {
  $this->actingAs($this->admin)->get('/pengguna')->assertOk()->assertDontSee($this->admin->password);
  $this->actingAs($this->petugas)->get('/pengguna')->assertForbidden();
  $must=User::factory()->create(['role'=>'ADMIN','must_change_password'=>true]);
  $this->actingAs($must)->get('/dashboard')->assertRedirect('/ganti-password');
 }
 public function test_import_does_not_downgrade_lunas_and_backup_zip(): void {
  $this->tax->update(['payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $csv="nop;nama_wp;alamat_objek;ketetapan;tahun;payment_status\n{$this->tax->nop};Budi Santoso;Krajan;110000;2026;BELUM_LUNAS\n";
  $file=UploadedFile::fake()->createWithContent('dhkp.csv',$csv);
  $this->actingAs($this->admin)->post('/data-pajak-import',['file'=>$file])->assertRedirect();
  $this->assertSame('LUNAS',$this->tax->fresh()->payment_status);
  $r=$this->actingAs($this->admin)->get('/backup/unduh')->assertOk();
  $zip=new \ZipArchive(); $this->assertTrue($zip->open($r->baseResponse->getFile()->getPathname())===true);
  $this->assertNotFalse($zip->getFromName('database.sqlite')); $this->assertNotFalse($zip->getFromName('MANIFEST.json')); $zip->close();
 }
}
