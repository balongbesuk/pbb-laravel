<?php
namespace Tests\Feature;
use App\Models\{Submission,TaxData,User,VillageConfig};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Paritas pengajuan BARU/MUTASI/PECAH/SPOP dengan formulir Next.js. */
class SubmissionParityTest extends TestCase {
 use RefreshDatabase;
 private User $admin;
 private TaxData $tax;
 private const NIK = '3500000000000001';
 private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8Xw8AAwMCAO+ip1sAAAAASUVORK5CYII=';

 protected function setUp(): void {
  parent::setUp();
  VillageConfig::create(['id'=>1,'nama_desa'=>'Balongbesuk','kecamatan'=>'Diwek',
   'kabupaten'=>'Jombang','alamat_kantor'=>'Jl. Raya Balongbesuk',
   'nama_kades'=>'Kades Uji','email'=>'desa@example.test','kode_pos'=>'61471',
   'tahun_pajak'=>2026]);
  $this->admin = User::create(['name'=>'Admin','username'=>'admin',
   'password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  $this->tax = TaxData::create(['nop'=>'35.17.040.019.006-0093.0',
   'nama_wp'=>'Budi Lama','alamat_objek'=>'Krajan','luas_tanah'=>300,
   'luas_bangunan'=>90,'ketetapan'=>100000,'sisa_tagihan'=>100000,'tahun'=>2026,
   'dusun'=>'Krajan','rt'=>'001','rw'=>'002','payment_status'=>'BELUM_LUNAS']);
 }

 private function baruPayload(array $dataOver = []): array {
  return ['type'=>'BARU','nama_pemohon'=>'Budi Santoso','telepon'=>'08123456789',
   'alamat'=>'Krajan','data'=>array_merge([
    'nomor_surat'=>'470/01/2026','nama_kades'=>'Kades Uji','nik_pemohon'=>self::NIK,
    'objek_nama'=>'Budi Santoso','objek_alamat'=>'Krajan RT 001 RW 002',
    'luas_tanah'=>200,'luas_bangunan'=>80], $dataOver)];
 }

 private function mutasiPayload(string $type = 'PECAH'): array {
  return ['type'=>$type,'nama_pemohon'=>'Budi Santoso','telepon'=>'08123456789',
   'alamat'=>'Krajan','nop'=>$this->tax->nop,'data'=>[
    'dasar'=>'WARIS','nomor_surat'=>'470/02/2026','nama_kades'=>'Kades Uji',
    'nik_pemohon'=>self::NIK,
    'lama'=>['nop'=>$this->tax->nop,'nama_wp'=>'Budi Lama','alamat'=>'Krajan',
     'luas_tanah'=>300,'luas_bangunan'=>90],
    'baru'=>[
     ['nop'=>'-','nama_wp'=>'Ani Baru','alamat'=>'Krajan','luas_tanah'=>150,'luas_bangunan'=>40],
     ['nop'=>'','nama_wp'=>'Cici Baru','alamat'=>'Krajan','luas_tanah'=>150,'luas_bangunan'=>0]],
    'luas_sebenarnya'=>'0','sisa'=>'HABIS']];
 }

 private function spopPayload(array $spopOver = []): array {
  $spop = array_merge([
   'transactionType'=>'PEMUTAKHIRAN','nop'=>'351704001900600930','nopBersama'=>'',
   'nopAsal'=>'351704001900600930','noSpptLama'=>'351704001900600930',
   'namaJalanObjek'=>'Krajan','nomorBlokObjek'=>'','desaObjek'=>'Balongbesuk',
   'rwObjek'=>'02','rtObjek'=>'01','statusSubjek'=>'PEMILIK','pekerjaan'=>'LAINNYA',
   'namaSubjekPajak'=>'Budi Santoso','npwp'=>'','namaJalanSubjek'=>'Krajan',
   'blokSubjek'=>'','desaSubjek'=>'Balongbesuk','rwSubjek'=>'02','rtSubjek'=>'01',
   'kabupaten'=>'Jombang','kodePosSubjek'=>'61471','nomorKtp'=>self::NIK,
   'luasTanah'=>'200','zonaNilaiTanah'=>'','jenisTanah'=>'TANAH_BANGUNAN',
   'jumlahBangunan'=>'1','namaPenandatangan'=>'Budi Santoso',
   'tanggalTandaTangan'=>'2026-12-21','petugasPendata'=>'','nipPetugasPendata'=>'',
   'pejabatBerwenang'=>'','nipPejabatBerwenang'=>'','jenisBangunan'=>'PERUMAHAN',
   'bangunanKe'=>'1','luasBangunan'=>'80','jumlahLantai'=>'1',
   'tahunDibangun'=>'2010','tahunRenovasi'=>'','dayaListrik'=>'900',
   'kondisi'=>'BAIK','konstruksi'=>'BETON','atap'=>'GENTENG_BIASA',
   'dinding'=>'BATA','lantai'=>'KERAMIK','langitLangit'=>'TRIPLEK'], $spopOver);
  return ['type'=>'SPOP','nama_pemohon'=>'Budi Santoso','telepon'=>'08123456789',
   'data'=>['spop'=>$spop]];
 }

 private function docxText(string $bin): string {
  $tmp = tempnam(sys_get_temp_dir(), 'docx');
  file_put_contents($tmp, $bin);
  $zip = new \ZipArchive();
  $zip->open($tmp);
  $xml = (string) $zip->getFromName('word/document.xml');
  $zip->close();
  @unlink($tmp);
  return $xml;
 }

 public function test_baru_valid_preview_docx_dan_cetak(): void {
  $this->post('/pengajuan', $this->baruPayload())->assertRedirect()
   ->assertSessionHas('success')->assertSessionHas('submission_type', 'BARU');
  $s = Submission::where('type', 'BARU')->firstOrFail();
  $this->assertMatchesRegularExpression('/^BARU-\d{8}-[A-Z0-9]{8}$/', $s->code);
  $this->assertSame(self::NIK, $s->data['nik_pemohon']);

  $preview = $this->post('/pengajuan/preview', $this->baruPayload())->assertOk();
  $this->assertSame(2, substr_count($preview->getContent(), 'class="letter-page"'));
  $preview->assertSee('Perihal : Pengajuan data/Obyek Pajak Baru atas', false)
   ->assertSee('SURAT KETERANGAN')->assertSee('KANTOR DESA');

  $docx = $this->get('/pengajuan/' . $s->code . '/docx')->assertOk();
  $this->assertStringContainsString('Perihal', $this->docxText($docx->getContent()));
  $this->assertStringContainsString('Budi Santoso', $this->docxText($docx->getContent()));

  $cetak = $this->get('/pengajuan/' . $s->code . '/cetak')->assertOk();
  $this->assertSame(2, substr_count($cetak->getContent(), 'class="letter-page"'));
  $this->get('/pengajuan/KODE-SALAH/cetak')->assertNotFound();
  $this->get('/pengajuan/KODE-SALAH/docx')->assertNotFound();
 }

 public function test_pecah_dua_baru_preview_lama_baru(): void {
  $this->post('/pengajuan', $this->mutasiPayload())->assertRedirect()
   ->assertSessionHas('submission_type', 'PECAH');
  $s = Submission::where('type', 'PECAH')->firstOrFail();
  $this->assertCount(2, $s->data['baru']);
  $this->assertSame($this->tax->nop, $s->nop);

  $preview = $this->post('/pengajuan/preview', $this->mutasiPayload())->assertOk();
  $this->assertSame(2, substr_count($preview->getContent(), 'class="letter-page"'));
  $preview->assertSee('Lama:')->assertSee('Baru:')->assertSee('Budi Lama')
   ->assertSee('Ani Baru')->assertSee('Cici Baru')
   ->assertSee('Perihal : Perubahan Mutasi/Pemecahan', false);
 }

 public function test_validasi_gagal(): void {
  $this->post('/pengajuan', $this->baruPayload(['nik_pemohon'=>'123']))
   ->assertSessionHasErrors('data.nik_pemohon');
  $this->post('/pengajuan', $this->baruPayload(['luas_tanah'=>0]))
   ->assertSessionHasErrors('data.luas_tanah');

  $mutasi = $this->mutasiPayload('MUTASI');
  $mutasi['data']['baru'][0]['luas_bangunan'] = 999;
  $this->post('/pengajuan', $mutasi)
   ->assertSessionHasErrors('data.baru.0.luas_bangunan');

  $pecahSatu = $this->mutasiPayload();
  $pecahSatu['data']['baru'] = [$pecahSatu['data']['baru'][0]];
  $this->post('/pengajuan', $pecahSatu)->assertSessionHasErrors('data.baru');

  $this->post('/pengajuan', $this->spopPayload(['desaObjek'=>'']))
   ->assertSessionHasErrors('data.spop.desaObjek');
  $this->post('/pengajuan/preview', $this->spopPayload(['jenisTanah'=>'ANEH']))
   ->assertStatus(422)->assertJsonValidationErrors('data.spop.jenisTanah');
  $this->assertSame(0, Submission::count());
 }

 public function test_spop_valid_preview_empat_dan_dua_halaman(): void {
  Storage::fake('local');
  $payload = $this->spopPayload();
  $payload['sket'] = UploadedFile::fake()
   ->createWithContent('sket.png', base64_decode(self::PNG));
  $this->post('/pengajuan', $payload)->assertRedirect()
   ->assertSessionHas('submission_type', 'SPOP');
  $s = Submission::where('type', 'SPOP')->firstOrFail();
  $this->assertNotEmpty($s->data['sket_path']);
  Storage::disk('local')->assertExists($s->data['sket_path']);
  $this->assertSame('Budi Santoso', $s->data['spop']['namaSubjekPajak']);

  $previewPayload = $this->spopPayload();
  $previewPayload['data']['sket_image'] = 'data:image/png;base64,' . self::PNG;
  $preview = $this->post('/pengajuan/preview', $previewPayload)->assertOk();
  $this->assertSame(4, substr_count($preview->getContent(), '<section class="page">'));
  $preview->assertSee('SURAT PEMBERITAHUAN OBJEK PAJAK')
   ->assertSee('data:image/png', false);

  $kosong = $this->post('/pengajuan/preview',
   $this->spopPayload(['jenisTanah'=>'TANAH_KOSONG']))->assertOk();
  $this->assertSame(2, substr_count($kosong->getContent(), '<section class="page">'));

  // Cetak publik menyematkan sket tersimpan, DOCX SPOP tidak tersedia.
  $this->get('/pengajuan/' . $s->code . '/cetak')->assertOk()
   ->assertSee('data:image/png', false);
  $this->get('/pengajuan/' . $s->code . '/docx')->assertNotFound();
 }

 public function test_status_publik_tersensor(): void {
  $this->post('/pengajuan', $this->baruPayload())->assertRedirect();
  $s = Submission::firstOrFail();
  $this->get('/pengajuan/status?code=' . $s->code)->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->component('Submission/Status')
    ->where('submission.code', $s->code)
    ->where('submission.type', 'BARU')
    ->where('submission.status', 'DIAJUKAN')
    ->where('submission.nama_pemohon_tersensor', 'Budi S.'))
   ->assertDontSee(self::NIK);
  $this->get('/pengajuan/status?code=TIDAK-ADA')->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->where('submission', null));
 }

 public function test_pin_mutasi_redirect_dan_prefill(): void {
  // Tanpa PIN, tax tidak ikut terkirim.
  $this->get('/pengajuan?type=MUTASI&tax_id=' . $this->tax->id)->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->component('Submission/Form')
    ->where('initialType', 'MUTASI')->where('tax', null)
    ->where('village.email', 'desa@example.test')
    ->where('village.kode_pos', '61471'));

  $digits = preg_replace('/\D/', '', $this->tax->nop);
  $pin = substr($digits, 13, 4);
  $this->post('/cek/pin', ['id'=>$this->tax->id,'pin'=>$pin,'tujuan'=>'mutasi'])
   ->assertRedirect('/pengajuan?type=MUTASI&tax_id=' . $this->tax->id);
  $this->get('/pengajuan?type=MUTASI&tax_id=' . $this->tax->id)->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->where('tax.nop', $this->tax->nop)
    ->where('tax.nama_wp', 'Budi Lama')->where('tax.luas_tanah', 300));

  $this->post('/cek/pin', ['id'=>$this->tax->id,'pin'=>$pin,'tujuan'=>'spop'])
   ->assertRedirect('/spop?tax_id=' . $this->tax->id);
  $this->get('/spop?tax_id=' . $this->tax->id)->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->where('initialType', 'SPOP')
    ->where('tax.nop', $this->tax->nop));
  $this->get('/pengajuan')->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->where('initialType', 'BARU'));
 }

 public function test_admin_filter_dan_proses_mutasi_menerapkan_nama(): void {
  $mutasi = $this->mutasiPayload('MUTASI');
  $mutasi['data']['baru'] = [$mutasi['data']['baru'][0]];
  $this->post('/pengajuan', $mutasi)->assertRedirect();
  $this->post('/pengajuan', $this->baruPayload())->assertRedirect();
  $s = Submission::where('type', 'MUTASI')->firstOrFail();

  $this->actingAs($this->admin)
   ->get('/pengajuan-masuk?type=MUTASI&q=' . $s->code)->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->component('Submission/Index')
    ->has('rows.data', 1)->where('rows.data.0.code', $s->code)
    ->where('filters.type', 'MUTASI'));
  $this->actingAs($this->admin)->get('/pengajuan-masuk?q=Ani')->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->has('rows.data', 0));

  $this->actingAs($this->admin)
   ->get('/pengajuan-masuk/' . $s->id . '/cetak')->assertOk()
   ->assertSee('Ani Baru');

  $this->actingAs($this->admin)->post('/pengajuan-masuk/' . $s->id,
   ['status'=>'SELESAI','catatan_admin'=>'Sudah diteruskan'])->assertRedirect();
  $this->assertSame('Ani Baru', $this->tax->fresh()->nama_wp);
  $this->assertSame($this->admin->id, $s->fresh()->processed_by);

  $this->actingAs($this->admin)
   ->get('/pengajuan-masuk?status=SELESAI')->assertOk()
   ->assertInertia(fn(AssertableInertia $p) => $p->has('rows.data', 1)
    ->where('rows.data.0.processor.name', 'Admin'));
 }

 public function test_legacy_pecah_bidang_dan_lspop_tetap_jalan(): void {
  $bidang = [['nama_wp'=>'Budi','alamat'=>'Jl A','luas_tanah'=>100,'luas_bangunan'=>40],
             ['nama_wp'=>'Ani','alamat'=>'Jl A','luas_tanah'=>80,'luas_bangunan'=>0]];
  $this->post('/pengajuan', ['type'=>'PECAH','nop'=>$this->tax->nop,
   'nama_pemohon'=>'Budi','data'=>['dasar'=>'WARIS','bidang'=>$bidang]])
   ->assertRedirect()->assertSessionHas('success');
  $s = Submission::where('type', 'PECAH')->firstOrFail();
  $this->assertStringStartsWith('PECAH-', $s->code);
  $this->assertCount(2, $s->data['bidang']);
  $docx = $this->get('/pengajuan/' . $s->code . '/docx')->assertOk();
  $this->assertStringContainsString('Ani', $this->docxText($docx->getContent()));

  $this->post('/pengajuan', ['type'=>'LSPOP','nama_pemohon'=>'Warga'])
   ->assertRedirect()->assertSessionHas('submission_type', 'SPOP');
  $this->assertDatabaseHas('submissions', ['type'=>'SPOP','nama_pemohon'=>'Warga']);
 }

 public function test_pengaturan_email_dan_kode_pos(): void {
  $this->actingAs($this->admin)->post('/pengaturan', [
   'nama_desa'=>'Balongbesuk','kecamatan'=>'Diwek','kabupaten'=>'Jombang',
   'alamat_kantor'=>'Jl. Raya','nama_kades'=>'Kades Uji',
   'email'=>'baru@example.test','kode_pos'=>'61472','tahun_pajak'=>2026,
   'jatuh_tempo'=>'31 Agustus','show_nominal_pajak'=>false,
   'show_receipt_public'=>true,'admin_fee'=>2000,
   'enable_bapenda_sync'=>false,'enable_public_gis'=>true,
   'enable_archive'=>true,'enable_push'=>true,'enable_pbb_mobile'=>true,
  ])->assertRedirect()->assertSessionHas('success');
  $cfg = VillageConfig::current();
  $this->assertSame('baru@example.test', $cfg->email);
  $this->assertSame('61472', $cfg->kode_pos);
 }
}
