<?php
namespace Tests\Feature;
use App\Models\{ArchiveFile,ExpoPushToken,PushSubscription,TaxData,User,VillageConfig};
use App\Services\PushNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Storage};
use Tests\TestCase;

/** Saklar Pengaturan harus menggating endpoint, bukan hanya tersimpan. */
class FeatureSwitchGateTest extends TestCase {
 use RefreshDatabase;
 private User $admin; private User $petugas; private TaxData $tax;
 protected function setUp(): void {
  parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026,'jatuh_tempo'=>'31 Agustus 2026']);
  $this->admin=User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $this->petugas=User::create(['name'=>'Petugas','username'=>'petugas','password'=>'password12345','role'=>'PENARIK','must_change_password'=>false]);
  $this->tax=TaxData::create(['nop'=>'35.17.040.019.006-0093.0','nama_wp'=>'Budi','alamat_objek'=>'Jl A',
   'ketetapan'=>100000,'sisa_tagihan'=>100000,'tahun'=>2026,'dusun'=>'Krajan',
   'payment_status'=>'BELUM_LUNAS','penarik_id'=>$this->petugas->id]);
 }
 private function setSwitch(string $key,?bool $value): void {
  DB::table('village_configs')->where('id',1)->update([$key=>$value]);
 }

 public function test_archive_switch_gates_routes_and_esppt(): void {
  Storage::fake('local');
  Storage::disk('local')->put('arsip/resmi.pdf','%PDF-RESMI');
  $a=ArchiveFile::create(['nop'=>$this->tax->nop,'tahun'=>2026,'nama_file'=>'esppt.pdf',
   'path'=>'arsip/resmi.pdf','mime'=>'application/pdf','review_status'=>'CONFIRMED']);
  // Saklar dimatikan lewat Pengaturan, seperti admin melakukannya.
  $this->actingAs($this->admin)->post('/pengaturan',['nama_desa'=>'Uji','tahun_pajak'=>2026,
   'jatuh_tempo'=>'31 Agustus 2026','enable_archive'=>false])->assertRedirect();
  $this->assertFalse(VillageConfig::current()->enable_archive);
  $this->actingAs($this->admin)->get('/arsip')->assertForbidden()
   ->assertSee('Arsip E-SPPT sedang dinonaktifkan');
  $this->actingAs($this->petugas)->get("/arsip/{$a->id}/unduh")->assertForbidden();
  $this->actingAs($this->admin)->post('/arsip',
   ['file'=>UploadedFile::fake()->create('sppt.pdf',10,'application/pdf')])->assertForbidden();
  $this->actingAs($this->admin)->post('/arsip-clear',['konfirmasi'=>'HAPUS ARSIP'])->assertForbidden();
  $this->actingAs($this->admin)->get("/esppt/{$this->tax->id}/unduh")->assertForbidden();
  $this->assertSame(1,ArchiveFile::count());
  // Dinyalakan lagi: arsip jalan seperti semula.
  $this->setSwitch('enable_archive',true);
  $this->actingAs($this->admin)->get('/arsip')->assertOk();
  $this->actingAs($this->petugas)->get("/arsip/{$a->id}/unduh")->assertOk();
 }

 public function test_push_switch_gates_subscribe_test_register_and_sending(): void {
  $payload=['endpoint'=>'https://push.example.com/sub/abc','keys'=>['p256dh'=>'kunci','auth'=>'rahasia']];
  $login=$this->postJson('/api/mobile/auth/login',['username'=>'petugas','password'=>'password12345'])->assertOk();
  $h=['Authorization'=>'Bearer '.$login->json('magicToken')];
  $this->setSwitch('enable_push',false);
  $this->actingAs($this->petugas)->postJson('/notifikasi/langganan',$payload)->assertForbidden()
   ->assertJsonPath('error','Notifikasi push sedang dinonaktifkan oleh admin desa.');
  $this->actingAs($this->petugas)->post('/notifikasi/uji')->assertForbidden();
  $this->withHeaders($h)->postJson('/api/mobile/push/register',
   ['token'=>'ExpoPushToken[abc123]'])->assertForbidden();
  $this->assertSame(0,PushSubscription::count());
  $this->assertSame(0,ExpoPushToken::count());
  // Langganan lama tidak dikirimi, walau VAPID terisi.
  PushSubscription::create(['user_id'=>$this->petugas->id,'endpoint'=>$payload['endpoint'],
   'p256dh'=>'kunci','auth'=>'rahasia']);
  config(['services.vapid.public_key'=>'kunci-publik','services.vapid.private_key'=>'kunci-privat']);
  $this->assertSame(['sent'=>0,'failed'=>0,'configured'=>true],
   PushNotifier::sendToUsers([$this->petugas->id],'Judul','Isi'));
  // Berhenti langganan tetap boleh agar langganan lama bisa dibersihkan.
  $this->actingAs($this->petugas)->deleteJson('/notifikasi/langganan',
   ['endpoint'=>$payload['endpoint']])->assertOk();
  $this->assertSame(0,PushSubscription::count());
 }

 public function test_mobile_switch_gates_api_but_connect_and_health_stay_open(): void {
  $login=$this->postJson('/api/mobile/auth/login',['username'=>'petugas','password'=>'password12345'])->assertOk();
  $h=['Authorization'=>'Bearer '.$login->json('magicToken')];
  $this->withHeaders($h)->getJson('/api/mobile/officer/taxpayers?tahun=2026')->assertOk();
  $this->setSwitch('enable_pbb_mobile',false);
  // Token lama pun ditolak, bukan hanya login baru.
  $this->withHeaders($h)->getJson('/api/mobile/officer/taxpayers?tahun=2026')->assertForbidden()
   ->assertJson(['success'=>false,'error'=>'PBB Mobile sedang dinonaktifkan oleh admin desa.']);
  $this->postJson('/api/mobile/auth/login',['username'=>'petugas','password'=>'password12345'])
   ->assertForbidden()->assertJsonPath('success',false);
  $this->postJson('/api/mobile/public/unmask',['nop'=>$this->tax->nop,'pin'=>'0093'])->assertForbidden();
  // connect/health tetap terbuka dan connect melaporkan status saklar.
  $this->getJson('/api/mobile/connect')->assertOk()
   ->assertJsonPath('data.enablePbbMobile',false);
  $this->getJson('/api/mobile/health')->assertOk()->assertJsonPath('status','ok');
 }

 public function test_null_switch_from_legacy_row_means_enabled(): void {
  // Baris lama sebelum kolom saklar ada bernilai null, fitur tidak boleh mati sendiri.
  $this->setSwitch('enable_archive',null);
  $this->setSwitch('enable_push',null);
  $this->actingAs($this->admin)->get('/arsip')->assertOk();
  $this->actingAs($this->petugas)->postJson('/notifikasi/langganan',
   ['endpoint'=>'https://push.example.com/sub/abc','keys'=>['p256dh'=>'kunci','auth'=>'rahasia']])->assertOk();
  $this->assertSame(1,PushSubscription::count());
 }
}
