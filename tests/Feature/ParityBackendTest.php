<?php
namespace Tests\Feature;
use App\Http\Controllers\ParityController;
use App\Models\{AppNotification,ArchiveFile,ExpoPushToken,MobileToken,PaymentLedger,TaxData,User,VillageConfig};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{Route,Storage};
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
/**
 * Backend paritas ParityController. Route didaftarkan lokal di test ini saja
 * (integrasi routes/* menyusul); nama method yang diuji = kontrak integrasi.
 */
class ParityBackendTest extends TestCase {
 use DatabaseMigrations;
 private User $admin,$petugas,$petugas2,$pengguna;
 private int $seq=0;
 protected function setUp(): void { parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Balongbesuk','tahun_pajak'=>2026,
   'show_nominal_pajak'=>false,'show_receipt_public'=>true]);
  $this->admin=User::factory()->create(['username'=>'admin','role'=>'ADMIN']);
  $this->petugas=User::factory()->create(['username'=>'petugas','role'=>'PENARIK','dusun'=>'Krajan','rt'=>'001','rw'=>'001']);
  $this->petugas2=User::factory()->create(['username'=>'petugas2','role'=>'PENARIK']);
  $this->pengguna=User::factory()->create(['username'=>'pengguna','role'=>'PENGGUNA']);
  Route::get('/_parity/template-dhkp.csv',[ParityController::class,'dhkpTemplateCsv']);
  Route::get('/_parity/template-dhkp.xlsx',[ParityController::class,'dhkpTemplateXlsx']);
  Route::get('/_parity/riwayat',[ParityController::class,'paymentHistory']);
  Route::get('/_parity/dashboard-trend',[ParityController::class,'dashboardTrend']);
  Route::get('/_parity/public/recent-payments',[ParityController::class,'publicRecentPayments']);
  Route::get('/_parity/public/region-unpaid',[ParityController::class,'publicRegionUnpaid']);
  Route::get('/_parity/mobile/notifications',[ParityController::class,'mobileNotifications']);
  Route::post('/_parity/mobile/notifications/read-all',[ParityController::class,'mobileNotificationsReadAll']);
  Route::post('/_parity/mobile/notifications/{id}/read',[ParityController::class,'mobileNotificationRead']);
  Route::post('/_parity/mobile/push/register',[ParityController::class,'mobilePushRegister']);
  Route::post('/_parity/mobile/push/unregister',[ParityController::class,'mobilePushUnregister']);
  Route::post('/_parity/mobile/public/unmask',[ParityController::class,'mobilePublicUnmask']);
  Route::post('/_parity/admin/tax/bulk-delete-year',[ParityController::class,'bulkDeleteTaxByYear']);
  Route::post('/_parity/admin/archive/clear',[ParityController::class,'archiveClear']);
 }
 private function tax(array $over=[]): TaxData {
  $n=++$this->seq;
  return TaxData::create($over+['nop'=>sprintf('35.17.118.001.001-%04d.0',$n),
   'nama_wp'=>'Budi Santoso '.$n,'alamat_objek'=>'Krajan','ketetapan'=>100000,
   'sisa_tagihan'=>100000,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'001','rw'=>'001',
   'payment_status'=>'BELUM_LUNAS']);
 }
 private function ledger(TaxData $t,array $over=[]): PaymentLedger {
  return PaymentLedger::create($over+['tax_data_id'=>$t->id,'nop'=>$t->nop,'tahun'=>$t->tahun,
   'nama_wp'=>$t->nama_wp,'from_status'=>'BELUM_LUNAS','to_status'=>'LUNAS',
   'amount_before'=>0,'amount_after'=>100000,'sisa_before'=>100000,'sisa_after'=>0,
   'tanggal_bayar'=>'2026-08-01','tempat_bayar'=>'Balai Desa','source'=>'MANUAL',
   'actor_id'=>$this->petugas->id]);
 }
 private function mobileHeaders(User $u): array {
  $token='token-uji-'.$u->id.'-'.uniqid();
  MobileToken::create(['user_id'=>$u->id,'token_hash'=>hash('sha256',$token),
   'expires_at'=>now()->addDays(90)]);
  return ['Authorization'=>'Bearer '.$token];
 }

 public function test_dhkp_template_csv_xlsx_officer_only(): void {
  $this->get('/_parity/template-dhkp.csv')->assertForbidden();
  $this->actingAs($this->pengguna)->get('/_parity/template-dhkp.csv')->assertForbidden();
  $csv=$this->actingAs($this->petugas)->get('/_parity/template-dhkp.csv')
   ->assertOk()->assertDownload('template-dhkp.csv')->streamedContent();
  $this->assertStringContainsString('nop;nama_wp;alamat_objek',$csv);
  $this->assertStringContainsString('payment_status',$csv);
  $this->assertStringContainsString('CONTOH NAMA WP',$csv);
  $xlsx=$this->actingAs($this->admin)->get('/_parity/template-dhkp.xlsx')
   ->assertOk()->assertDownload('template-dhkp.xlsx')->getContent();
  $this->assertStringStartsWith('PK',$xlsx); // zip xlsx
  $tmp=tempnam(sys_get_temp_dir(),'xlsx'); file_put_contents($tmp,$xlsx);
  $zip=new \ZipArchive(); $zip->open($tmp);
  $sheet=$zip->getFromName('xl/worksheets/sheet1.xml'); $zip->close(); @unlink($tmp);
  $this->assertStringContainsString('nama_wp',$sheet);
  $this->assertStringContainsString('35.17.118.001.001-0001.0',$sheet);
 }

 public function test_payment_history_props_and_penarik_scope(): void {
  $a=$this->tax(['penarik_id'=>$this->petugas->id]);
  $b=$this->tax(['penarik_id'=>$this->petugas2->id]);
  $this->ledger($a);
  $this->ledger($b,['actor_id'=>$this->petugas2->id]);
  $this->ledger($a,['to_status'=>'BELUM_LUNAS','amount_before'=>100000,'amount_after'=>0]);
  $this->actingAs($this->pengguna)->get('/_parity/riwayat')->assertForbidden();
  // PENARIK hanya riwayat tindakannya sendiri (2 dari 3)
  $this->actingAs($this->petugas)->get('/_parity/riwayat?tahun=2026')->assertOk()
   ->assertInertia(fn(AssertableInertia $p)=>$p->component('PaymentHistory')
    ->where('summary.total',2)->where('summary.lunas',1)
    ->where('summary.totalMasuk',100000)->has('rows.data',2)->has('tahunList')->has('sourceList'));
  // ADMIN semua + filter status
  $this->actingAs($this->admin)->get('/_parity/riwayat?tahun=2026&status=LUNAS')->assertOk()
   ->assertInertia(fn(AssertableInertia $p)=>$p->where('summary.total',2)->has('rows.data',2));
 }

 public function test_public_recent_and_region_unpaid_masked(): void {
  $lunas=$this->tax(['nama_wp'=>'Budi Santoso','payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $this->ledger($lunas);
  $this->tax(['nama_wp'=>'Siti Aminah']);
  $this->tax(['nama_wp'=>'Joko Prasetyo','rt'=>'002']);
  $recent=$this->getJson('/_parity/public/recent-payments')->assertOk()
   ->assertJsonPath('success',true)->json('data.0');
  $this->assertSame('Budi S.',$recent['nama']);
  $this->assertSame('35.17.XXX.XXX-XXXX.X',$recent['nop']);
  $this->assertNull($recent['nominal']); // show_nominal_pajak=false
  $this->assertStringContainsString('Dusun Krajan',$recent['wilayah']);
  // tanpa wilayah ditolak (bukan unduhan semua penunggak)
  $this->getJson('/_parity/public/region-unpaid')->assertStatus(422);
  $unpaid=$this->getJson('/_parity/public/region-unpaid?dusun=Krajan&rt=001')->assertOk()
   ->assertJsonPath('total',1)->json('data.0');
  $this->assertSame('Siti A.',$unpaid['nama']);
  $this->assertNull($unpaid['sisa']);
  // nominal tampil hanya bila pengaturan mengizinkan
  VillageConfig::current()->update(['show_nominal_pajak'=>true]);
  $this->getJson('/_parity/public/region-unpaid?dusun=Krajan')->assertOk()
   ->assertJsonPath('total',2)->assertJsonPath('totalSisa',200000)
   ->assertJsonPath('data.0.sisa',100000);
 }

 public function test_mobile_notifications_and_push_register(): void {
  $h=$this->mobileHeaders($this->petugas);
  $this->getJson('/_parity/mobile/notifications')->assertUnauthorized();
  AppNotification::notify([$this->petugas->id],'Halo','Isi','/dashboard');
  AppNotification::notify([$this->petugas2->id],'Milik orang lain');
  $n=AppNotification::where('user_id',$this->petugas->id)->firstOrFail();
  $this->withHeaders($h)->getJson('/_parity/mobile/notifications')->assertOk()
   ->assertJsonPath('unreadCount',1)->assertJsonPath('data.0.title','Halo')
   ->assertJsonCount(1,'data');
  // notifikasi orang lain tidak bisa ditandai (404, tidak bocor)
  $other=AppNotification::where('user_id',$this->petugas2->id)->firstOrFail();
  $this->withHeaders($h)->postJson('/_parity/mobile/notifications/'.$other->id.'/read')->assertNotFound();
  $this->withHeaders($h)->postJson('/_parity/mobile/notifications/'.$n->id.'/read')
   ->assertOk()->assertJsonPath('unreadCount',0);
  $this->assertNotNull($n->fresh()->read_at);
  AppNotification::notify([$this->petugas->id],'Lagi');
  $this->withHeaders($h)->postJson('/_parity/mobile/notifications/read-all')
   ->assertOk()->assertJsonPath('updated',1)->assertJsonPath('unreadCount',0);
  // push: format Expo wajib, daftar ulang token sama berpindah pengguna
  $this->withHeaders($h)->postJson('/_parity/mobile/push/register',['token'=>'bukan-token'])
   ->assertStatus(422);
  $token='ExponentPushToken[abcDEF123_-]';
  $this->withHeaders($h)->postJson('/_parity/mobile/push/register',
   ['token'=>$token,'platform'=>'android','deviceName'=>'HP Petugas'])->assertOk();
  $this->assertDatabaseHas('expo_push_tokens',['token'=>$token,'user_id'=>$this->petugas->id,'platform'=>'android']);
  $h2=$this->mobileHeaders($this->petugas2);
  $this->withHeaders($h2)->postJson('/_parity/mobile/push/register',['token'=>$token])->assertOk();
  $this->assertSame(1,ExpoPushToken::count());
  $this->assertSame($this->petugas2->id,ExpoPushToken::first()->user_id);
  // unregister hanya milik sendiri, idempoten
  $this->withHeaders($h)->postJson('/_parity/mobile/push/unregister',['token'=>$token])
   ->assertOk()->assertJsonPath('deleted',0);
  $this->withHeaders($h2)->postJson('/_parity/mobile/push/unregister',['token'=>$token])
   ->assertOk()->assertJsonPath('deleted',1);
  $this->assertSame(0,ExpoPushToken::count());
 }

 public function test_mobile_public_unmask_pin_and_rate_limit(): void {
  $t=$this->tax(['nama_wp'=>'Budi Santoso','penarik_id'=>$this->petugas->id]);
  $pin=substr(preg_replace('/\D/','',$t->nop),13,4);
  // PIN salah dan NOP tidak ada: pesan sama
  $this->postJson('/_parity/mobile/public/unmask',['nop'=>$t->nop,'pin'=>'9999'])
   ->assertStatus(422)->assertJsonPath('error','NOP atau PIN tidak valid.');
  $this->postJson('/_parity/mobile/public/unmask',['nop'=>'35.17.118.001.001-9999.0','pin'=>'9999'])
   ->assertStatus(422)->assertJsonPath('error','NOP atau PIN tidak valid.');
  $data=$this->postJson('/_parity/mobile/public/unmask',['nop'=>$t->nop,'pin'=>$pin])
   ->assertOk()->json('data');
  $this->assertSame('Budi Santoso',$data['namaWp']);
  $this->assertSame($t->nop,$data['nop']);
  $this->assertSame($this->petugas->name,$data['penarik']['name']);
  $this->assertDatabaseHas('audit_logs',['action'=>'PUBLIC_UNMASK']);
  // batas 5/menit per IP+NOP (2 sudah terpakai di atas untuk NOP ini: 1 salah + 1 benar)
  for($i=0;$i<3;$i++)
   $this->postJson('/_parity/mobile/public/unmask',['nop'=>$t->nop,'pin'=>'9999'])->assertStatus(422);
  $this->postJson('/_parity/mobile/public/unmask',['nop'=>$t->nop,'pin'=>$pin])->assertStatus(429);
 }

 public function test_bulk_delete_tax_by_year_admin_confirmation(): void {
  $a=$this->tax(); $this->tax(); $lama=$this->tax(['tahun'=>2025]);
  $this->ledger($a);
  $this->actingAs($this->petugas)->postJson('/_parity/admin/tax/bulk-delete-year',
   ['tahun'=>2026,'konfirmasi'=>'HAPUS 2026'])->assertForbidden();
  $this->actingAs($this->admin)->postJson('/_parity/admin/tax/bulk-delete-year',
   ['tahun'=>2026,'konfirmasi'=>'hapus 2026'])->assertStatus(422);
  $this->assertSame(2,TaxData::where('tahun',2026)->count());
  $this->actingAs($this->admin)->postJson('/_parity/admin/tax/bulk-delete-year',
   ['tahun'=>2026,'konfirmasi'=>'HAPUS 2026'])->assertOk()->assertJsonPath('data.deleted',2);
  $this->assertSame(0,TaxData::where('tahun',2026)->count());
  $this->assertDatabaseHas('tax_data',['id'=>$lama->id]);
  // ledger tetap ada, relasi dilepas
  $this->assertSame(1,PaymentLedger::count());
  $this->assertNull(PaymentLedger::first()->tax_data_id);
  $this->assertDatabaseHas('audit_logs',['action'=>'TAX_BULK_DELETE_YEAR','actor_id'=>$this->admin->id]);
 }

 public function test_archive_clear_admin_confirmation_and_files(): void {
  Storage::fake('local');
  Storage::disk('local')->put('arsip/a.pdf','pdf-a');
  Storage::disk('local')->put('arsip/b.pdf','pdf-b');
  Storage::disk('local')->put('pbb-next/maps/wp.json','{}');
  ArchiveFile::create(['nama_file'=>'a.pdf','path'=>'arsip/a.pdf','tahun'=>2026]);
  ArchiveFile::create(['nama_file'=>'b.pdf','path'=>'arsip/b.pdf','tahun'=>2025]);
  // baris korup menunjuk file non-arsip: baris dihapus, file TIDAK ikut terhapus
  ArchiveFile::create(['nama_file'=>'wp.json','path'=>'pbb-next/maps/wp.json','tahun'=>2026]);
  $this->actingAs($this->petugas)->postJson('/_parity/admin/archive/clear',
   ['konfirmasi'=>'HAPUS ARSIP'])->assertForbidden();
  $this->actingAs($this->admin)->postJson('/_parity/admin/archive/clear',
   ['konfirmasi'=>'HAPUS'])->assertStatus(422);
  // per tahun: konfirmasi menyebut tahun
  $this->actingAs($this->admin)->postJson('/_parity/admin/archive/clear',
   ['tahun'=>2026,'konfirmasi'=>'HAPUS ARSIP'])->assertStatus(422);
  $this->actingAs($this->admin)->postJson('/_parity/admin/archive/clear',
   ['tahun'=>2026,'konfirmasi'=>'HAPUS ARSIP 2026'])->assertOk()
   ->assertJsonPath('data.deleted',2)->assertJsonPath('data.filesDeleted',1);
  Storage::disk('local')->assertMissing('arsip/a.pdf');
  Storage::disk('local')->assertExists('arsip/b.pdf');
  Storage::disk('local')->assertExists('pbb-next/maps/wp.json');
  $this->actingAs($this->admin)->postJson('/_parity/admin/archive/clear',
   ['konfirmasi'=>'HAPUS ARSIP'])->assertOk()->assertJsonPath('data.deleted',1);
  $this->assertSame(0,ArchiveFile::count());
  $this->assertDatabaseHas('audit_logs',['action'=>'ARCHIVE_CLEAR','actor_id'=>$this->admin->id]);
 }

 public function test_dashboard_trend_and_rt_rw(): void {
  $a=$this->tax(['penarik_id'=>$this->petugas->id,'payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $this->tax(['penarik_id'=>$this->petugas->id]);
  $this->tax(['rt'=>'002','penarik_id'=>$this->petugas2->id]);
  $this->tax(['tahun'=>2025,'payment_status'=>'LUNAS','pembayaran'=>50000,'ketetapan'=>50000,'sisa_tagihan'=>0]);
  $this->ledger($a); // Agustus 2026
  $this->actingAs($this->pengguna)->getJson('/_parity/dashboard-trend')->assertForbidden();
  $data=$this->actingAs($this->admin)->getJson('/_parity/dashboard-trend?tahun=2026')
   ->assertOk()->json('data');
  $this->assertCount(12,$data['trendBulanan']);
  $this->assertSame(1,$data['trendBulanan'][7]['jumlah']);
  $this->assertEquals(100000,$data['trendBulanan'][7]['total']);
  $this->assertCount(2,$data['perTahun']);
  $rt1=collect($data['perRtRw'])->firstWhere('rt','001');
  $this->assertSame(2,$rt1['total']); $this->assertSame(1,$rt1['lunas']);
  $this->assertEquals(50.0,$rt1['persen']);
  // PENARIK hanya wilayahnya
  $data2=$this->actingAs($this->petugas)->getJson('/_parity/dashboard-trend?tahun=2026')
   ->assertOk()->json('data');
  $this->assertCount(1,$data2['perRtRw']);
  $this->assertSame(2,$data2['perRtRw'][0]['total']);
 }
}
