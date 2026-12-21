<?php
namespace Tests\Feature;
use App\Models\{AppNotification,ArchiveFile,AuditLog,TaxData,User,VillageConfig};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Hash,Storage};
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
/** Gap paritas: penugasan wilayah, notifikasi in-app, profil+tanda tangan,
 *  unduh E-SPPT warga PIN, backup terjadwal, paket install/update aaPanel. */
class GapParitasTest extends TestCase {
 use DatabaseMigrations;
 private User $admin,$petugas,$petugas2,$pengguna;
 private int $seq=0;
 private const PNG='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=';
 protected function setUp(): void { parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Balongbesuk','tahun_pajak'=>2026,'show_receipt_public'=>true]);
  $this->admin=User::factory()->create(['username'=>'admin','role'=>'ADMIN']);
  $this->petugas=User::factory()->create(['username'=>'petugas','role'=>'PENARIK']);
  $this->petugas2=User::factory()->create(['username'=>'petugas2','role'=>'PENARIK']);
  $this->pengguna=User::factory()->create(['username'=>'pengguna','role'=>'PENGGUNA']);
 }
 private function tax(array $over=[]): TaxData {
  $n=++$this->seq;
  return TaxData::create($over+['nop'=>sprintf('35.17.118.001.001-%04d.0',$n),
   'nama_wp'=>'WP '.$n,'alamat_objek'=>'Krajan','ketetapan'=>100000,'sisa_tagihan'=>100000,
   'tahun'=>2026,'dusun'=>'Krajan','rt'=>'001','rw'=>'001','payment_status'=>'BELUM_LUNAS']);
 }

 // 1) Penugasan wilayah bulk/by-filter + pilihan ID
 public function test_assignment_preview_filter_ids_audit_notification(): void {
  $a=$this->tax(); $b=$this->tax(['rt'=>'002']); $c=$this->tax(['dusun'=>'Sumberjo']);
  $d=$this->tax(['payment_status'=>'LUNAS']);
  $this->actingAs($this->petugas)->get('/penugasan-wilayah')->assertForbidden();
  $this->actingAs($this->admin)
   ->get('/penugasan-wilayah?preview=1&tahun=2026&dusun=Krajan&status=BELUM_LUNAS')
   ->assertOk()->assertInertia(fn(AssertableInertia $p)=>$p->component('Assignment')
    ->where('preview.count',2)->has('preview.rows',2));
  // by-filter: hanya Krajan + BELUM_LUNAS (a,b); c dusun lain, d sudah lunas
  $this->actingAs($this->admin)->post('/penugasan-wilayah',
   ['tahun'=>2026,'dusun'=>'Krajan','status'=>'BELUM_LUNAS','penarik_id'=>$this->petugas->id])
   ->assertRedirect()->assertSessionHas('success');
  $this->assertSame($this->petugas->id,$a->fresh()->penarik_id);
  $this->assertSame($this->petugas->id,$b->fresh()->penarik_id);
  $this->assertNull($c->fresh()->penarik_id);
  $this->assertNull($d->fresh()->penarik_id);
  $this->assertDatabaseHas('audit_logs',['action'=>'ASSIGN_REGION','actor_id'=>$this->admin->id]);
  $this->assertDatabaseHas('app_notifications',['user_id'=>$this->petugas->id,'title'=>'Penugasan wilayah baru']);
  // pilihan ID + lepas penugasan
  $this->actingAs($this->admin)->post('/penugasan-wilayah',
   ['ids'=>[$c->id],'penarik_id'=>$this->petugas2->id])->assertRedirect();
  $this->assertSame($this->petugas2->id,$c->fresh()->penarik_id);
  $this->actingAs($this->admin)->post('/penugasan-wilayah',
   ['ids'=>[$c->id],'penarik_id'=>null])->assertRedirect();
  $this->assertNull($c->fresh()->penarik_id);
  // PENGGUNA tidak boleh jadi penarik; PENARIK tidak boleh menugaskan
  $this->actingAs($this->admin)->post('/penugasan-wilayah',
   ['ids'=>[$a->id],'penarik_id'=>$this->pengguna->id])->assertStatus(422);
  $this->actingAs($this->petugas)->post('/penugasan-wilayah',
   ['ids'=>[$a->id],'penarik_id'=>$this->petugas2->id])->assertForbidden();
 }

 // 2) Notifikasi in-app: daftar, tandai dibaca/semua, badge, pemicu transfer+pengajuan
 public function test_notifications_list_read_badge_and_triggers(): void {
  $tax=$this->tax(['penarik_id'=>$this->petugas->id]);
  $this->actingAs($this->petugas)->post('/transfer',
   ['tax_data_id'=>$tax->id,'receiver_id'=>$this->petugas2->id])->assertRedirect();
  $n=AppNotification::where('user_id',$this->petugas2->id)->firstOrFail();
  $this->assertSame('Permintaan transfer WP',$n->title);
  $this->actingAs($this->petugas2)->get('/dashboard')->assertOk()
   ->assertInertia(fn(AssertableInertia $p)=>$p->where('notificationsUnread',1));
  $this->actingAs($this->petugas2)->get('/notifikasi')->assertOk()
   ->assertInertia(fn(AssertableInertia $p)=>$p->component('Notifications')
    ->where('unreadCount',1)->has('items.data',1));
  // orang lain tidak bisa menandai
  $this->actingAs($this->petugas)->post('/notifikasi/'.$n->id.'/baca')->assertForbidden();
  $this->actingAs($this->petugas2)->post('/notifikasi/'.$n->id.'/baca')->assertRedirect();
  $this->assertNotNull($n->fresh()->read_at);
  // respons transfer memberi tahu pengirim
  $transfer=\App\Models\TransferRequest::firstOrFail();
  $this->actingAs($this->petugas2)->post('/transfer/'.$transfer->id.'/respons',['status'=>'ACCEPTED'])
   ->assertRedirect();
  $this->assertSame($this->petugas2->id,$tax->fresh()->penarik_id);
  $this->assertDatabaseHas('app_notifications',['user_id'=>$this->petugas->id,'title'=>'Transfer WP ACCEPTED']);
  // pengajuan masuk memberi tahu semua admin
  $this->post('/pengajuan',['type'=>'SPOP','nama_pemohon'=>'Warga'])->assertRedirect();
  $this->assertDatabaseHas('app_notifications',['user_id'=>$this->admin->id,'title'=>'Pengajuan SPOP masuk']);
  // tandai semua
  AppNotification::notify([$this->admin->id],'Lainnya');
  $this->actingAs($this->admin)->post('/notifikasi/baca-semua')->assertRedirect();
  $this->assertSame(0,AppNotification::unreadCount($this->admin->id));
 }

 // 3) Profil + avatar/tanda tangan privat + tampil di kwitansi
 public function test_profile_password_avatar_signature(): void {
  Storage::fake('local');
  $this->actingAs($this->petugas)->put('/profil',
   ['name'=>'Petugas Baru','phone_number'=>'08123456789'])->assertRedirect();
  $this->assertSame('Petugas Baru',$this->petugas->fresh()->name);
  $this->assertSame('08123456789',$this->petugas->fresh()->phone_number);
  $this->actingAs($this->petugas)->post('/profil/password',
   ['current_password'=>'salah','password'=>'password-baru-123','password_confirmation'=>'password-baru-123'])
   ->assertStatus(422);
  $this->actingAs($this->petugas)->post('/profil/password',
   ['current_password'=>'password','password'=>'password-baru-123','password_confirmation'=>'password-baru-123'])
   ->assertRedirect();
  $this->assertTrue(Hash::check('password-baru-123',$this->petugas->fresh()->password));
  // unggah tidak valid: bukan gambar + terlalu besar
  $this->actingAs($this->petugas)->post('/profil/avatar',
   ['file'=>UploadedFile::fake()->createWithContent('x.txt','bukan gambar')])
   ->assertSessionHasErrors('file');
  $this->actingAs($this->petugas)->post('/profil/avatar',
   ['file'=>UploadedFile::fake()->createWithContent('besar.png',base64_decode(self::PNG).str_repeat('a',2200*1024))])
   ->assertSessionHasErrors('file');
  // unggah sah tersimpan privat
  $png=fn($name)=>UploadedFile::fake()->createWithContent($name,base64_decode(self::PNG));
  $this->actingAs($this->petugas)->post('/profil/avatar',['file'=>$png('avatar.png')])->assertRedirect();
  $this->actingAs($this->petugas)->post('/profil/tanda-tangan',['file'=>$png('ttd.png')])->assertRedirect();
  $u=$this->petugas->fresh();
  $this->assertNotNull($u->avatar_path); $this->assertNotNull($u->signature_path);
  Storage::disk('local')->assertExists($u->avatar_path);
  Storage::disk('local')->assertExists($u->signature_path);
  // avatar hanya login; tanda tangan tanpa login/PIN ditolak
  auth()->logout(); session()->flush();
  $this->get('/avatar/'.$u->id)->assertRedirect('/login');
  $this->get('/tanda-tangan/'.$u->id)->assertUnauthorized();
  $this->actingAs($this->pengguna)->get('/avatar/'.$u->id)->assertOk();
  // kwitansi warga PIN: tanda tangan tampil + gambar bisa dimuat dengan sesi PIN
  $tax=$this->tax(['penarik_id'=>$u->id,'payment_status'=>'LUNAS','pembayaran'=>100000,'sisa_tagihan'=>0]);
  $pin=substr(preg_replace('/\D/','',$tax->nop),13,4);
  $this->post('/cek/pin',['id'=>$tax->id,'pin'=>$pin])->assertRedirect('/kwitansi/'.$tax->id);
  $this->withSession(['pin_verified'=>[$tax->id=>true]])->get('/kwitansi/'.$tax->id)
   ->assertOk()->assertInertia(fn(AssertableInertia $p)=>$p->component('Receipt')
    ->where('tax.penarik.has_signature',true)->missing('tax.penarik.signature_path'));
  $this->withSession(['pin_verified'=>[$tax->id=>true]])->get('/tanda-tangan/'.$u->id)->assertOk();
  // hapus tanda tangan
  $this->actingAs($this->petugas)->delete('/profil/tanda-tangan')->assertRedirect();
  $this->assertNull($this->petugas->fresh()->signature_path);
 }

 // 4) Unduh E-SPPT warga dengan PIN
 public function test_esppt_download_requires_pin_and_confirmed_archive(): void {
  Storage::fake('local');
  $tax=$this->tax();
  Storage::disk('local')->put('arsip/resmi.pdf','%PDF-ESPPT-RESMI');
  Storage::disk('local')->put('arsip/draf.pdf','%PDF-DRAF-BELUM-KONFIRMASI');
  ArchiveFile::create(['nop'=>$tax->nop,'tahun'=>2026,'nama_file'=>'esppt-2026.pdf',
   'path'=>'arsip/resmi.pdf','mime'=>'application/pdf','review_status'=>'CONFIRMED']);
  // draf lebih baru dengan NOP+tahun sama tidak boleh ikut terunduh
  ArchiveFile::create(['nop'=>$tax->nop,'tahun'=>2026,'nama_file'=>'draf.pdf',
   'path'=>'arsip/draf.pdf','mime'=>'application/pdf','review_status'=>'PENDING']);
  $this->get('/esppt/'.$tax->id.'/unduh')->assertUnauthorized();
  $pin=substr(preg_replace('/\D/','',$tax->nop),13,4);
  $this->post('/cek/pin',['id'=>$tax->id,'pin'=>'9999','tujuan'=>'esppt'])->assertSessionHasErrors('pin');
  $this->post('/cek/pin',['id'=>$tax->id,'pin'=>$pin,'tujuan'=>'esppt'])
   ->assertRedirect('/esppt/'.$tax->id.'/unduh');
  $r=$this->withSession(['pin_verified'=>[$tax->id=>true]])->get('/esppt/'.$tax->id.'/unduh')->assertOk();
  $this->assertSame('%PDF-ESPPT-RESMI',$r->streamedContent());
  $this->assertDatabaseHas('audit_logs',['action'=>'ESPPT_DOWNLOAD']);
  // tahun tidak cocok / hanya draf: 404 sesudah PIN, bukan bocor
  $lain=$this->tax(['tahun'=>2025]);
  ArchiveFile::create(['nop'=>$lain->nop,'tahun'=>2026,'nama_file'=>'x.pdf',
   'path'=>'arsip/resmi.pdf','mime'=>'application/pdf','review_status'=>'CONFIRMED']);
  $this->withSession(['pin_verified'=>[$lain->id=>true]])->get('/esppt/'.$lain->id.'/unduh')->assertNotFound();
  $drafSaja=$this->tax();
  ArchiveFile::create(['nop'=>$drafSaja->nop,'tahun'=>2026,'nama_file'=>'d.pdf',
   'path'=>'arsip/draf.pdf','mime'=>'application/pdf','review_status'=>'PENDING']);
  $this->withSession(['pin_verified'=>[$drafSaja->id=>true]])->get('/esppt/'.$drafSaja->id.'/unduh')->assertNotFound();
 }

 // 5) Backup terjadwal: command + retensi + scheduler
 public function test_backup_command_retention_and_schedule(): void {
  Storage::fake('local');
  Storage::disk('local')->put('arsip/contoh.pdf','%PDF-CONTOH');
  $dir=sys_get_temp_dir().'/pbb-backup-uji-'.uniqid(); mkdir($dir,0775,true);
  $lama=$dir.'/backup-pbb-20000101-000000.zip';
  file_put_contents($lama,'lama'); touch($lama,time()-30*86400);
  $this->artisan('backup:run',['--dir'=>$dir])->assertExitCode(0);
  $zips=glob($dir.'/backup-pbb-*.zip');
  $this->assertCount(1,$zips,'backup lama melewati retensi harus terhapus');
  $zip=new \ZipArchive(); $this->assertTrue($zip->open($zips[0])===true);
  $this->assertNotFalse($zip->getFromName('database.sqlite'));
  $this->assertNotFalse($zip->getFromName('MANIFEST.json'));
  $this->assertSame('%PDF-CONTOH',$zip->getFromName('storage/arsip/contoh.pdf'));
  $this->assertFalse($zip->getFromName('.env'),'rahasia .env tidak boleh ikut backup');
  $zip->close();
  $this->assertDatabaseHas('audit_logs',['action'=>'BACKUP_RUN']);
  $this->artisan('schedule:list')->expectsOutputToContain('backup:run')->assertExitCode(0);
  array_map('unlink',glob($dir.'/*')); rmdir($dir);
 }

 // 6) Paket install/update aaPanel: skrip sah + dry-run + dokumentasi tertaut
 public function test_release_package_scripts_and_docs(): void {
  foreach (['paket-rilis.sh','update-aapanel.sh'] as $s) {
   $path=base_path('scripts/'.$s);
   $this->assertFileExists($path);
   exec('bash -n '.escapeshellarg($path).' 2>&1',$out,$code);
   $this->assertSame(0,$code,"bash -n $s");
  }
  exec('bash '.escapeshellarg(base_path('scripts/paket-rilis.sh')).' --dry-run 2>&1',$out,$code);
  $this->assertSame(0,$code);
  $this->assertStringContainsString('tanpa .env/database/storage privat',implode("\n",$out));
  $paket=file_get_contents(base_path('scripts/paket-rilis.sh'));
  $this->assertStringContainsString("exclude '/.env'",$paket);
  $this->assertStringContainsString('public/build/manifest.json',$paket);
  $update=file_get_contents(base_path('scripts/update-aapanel.sh'));
  $this->assertStringContainsString('storage/app/backups/update-',$update);
  $this->assertStringContainsString('migrate --force',$update);
  $this->assertFileExists(base_path('docs/INSTAL-UPDATE-AAPANEL.md'));
  $this->assertStringContainsString('docs/INSTAL-UPDATE-AAPANEL.md',file_get_contents(base_path('README.md')));
 }
}
