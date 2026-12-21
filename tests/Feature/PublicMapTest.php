<?php
namespace Tests\Feature;
use App\Models\{TaxData,User,VillageConfig};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicMapTest extends TestCase {
 use RefreshDatabase;
 private VillageConfig $cfg;
 protected function setUp(): void {
  parent::setUp();
  Storage::fake('local');
  $this->cfg=VillageConfig::create(['id'=>1,'nama_desa'=>'Uji','tahun_pajak'=>2026,
   'enable_public_gis'=>true,'show_nominal_pajak'=>false]);
  User::create(['name'=>'Admin','username'=>'admin','password'=>'password12345','role'=>'ADMIN','must_change_password'=>false]);
  TaxData::create(['nop'=>'35.17.040.019.006-0093.0','nama_wp'=>'Budi Santoso','alamat_objek'=>'Jl Rahasia 1',
   'ketetapan'=>100000,'sisa_tagihan'=>75000,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'01','rw'=>'02','payment_status'=>'BELUM_LUNAS']);
  Storage::disk('local')->put('pbb-next/maps/wp.json',json_encode([
   'type'=>'FeatureCollection','features'=>[[
    'type'=>'Feature',
    'geometry'=>['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.21,-7.5],[112.21,-7.51],[112.2,-7.5]]]],
    'properties'=>['name'=>'Budi Santoso','fullNop'=>'351704001900600930','nop'=>'35.17.040.019.006-0093.0','blok'=>'006','alamat'=>'Jl Rahasia 1'],
   ]],
  ]));
 }
 public function test_public_map_sanitized_and_nominal_hidden(): void {
  $r=$this->getJson('/api-peta/publik')->assertOk()
   ->assertJsonPath('features.0.properties.nama','Budi S.')
   ->assertJsonPath('features.0.properties.payment_status','BELUM_LUNAS')
   ->assertJsonPath('features.0.properties.nominal',null);
  $body=$r->getContent();
  $this->assertStringNotContainsString('351704001900600930',$body);
  $this->assertStringNotContainsString('35.17.040.019.006-0093.0',$body);
  $this->assertStringNotContainsString('Santoso',$body);
  $this->assertStringNotContainsString('Rahasia',$body);
  $this->assertStringNotContainsString('fullNop',$body);
 }
 public function test_public_map_nominal_follows_setting_and_switch_off_404(): void {
  $this->cfg->update(['show_nominal_pajak'=>true]);
  $this->getJson('/api-peta/publik')->assertOk()->assertJsonPath('features.0.properties.nominal',75000);
  $this->cfg->update(['enable_public_gis'=>false]);
  $this->getJson('/api-peta/publik')->assertNotFound();
 }
 public function test_admin_can_toggle_public_map_in_settings(): void {
  $admin=User::first();
  $this->actingAs($admin)->post('/pengaturan',[
   'nama_desa'=>'Uji','tahun_pajak'=>2026,'jatuh_tempo'=>'31 Agustus','admin_fee'=>2000,
   'show_nominal_pajak'=>false,'show_receipt_public'=>true,'enable_bapenda_sync'=>false,'enable_public_gis'=>false,
  ])->assertRedirect()->assertSessionHas('success');
  $this->assertFalse($this->cfg->fresh()->enable_public_gis);
 }
 public function test_tile_layer_sends_referrer_and_portal_hides_turnstile_warning(): void {
  // Kebijakan tile OSM: tanpa Referer tile diblokir 403, padahal header
  // global Referrer-Policy same-origin menahannya. Tile wajib origin-only.
  $tile=file_get_contents(resource_path('js/baseTileLayer.js'));
  $this->assertStringContainsString("referrerPolicy: 'strict-origin-when-cross-origin'",$tile);
  $this->assertStringContainsString('openstreetmap.org/copyright',$tile);
  foreach(['js/Pages/PublicMap.jsx','js/Pages/Gis.jsx'] as $page)
   $this->assertStringContainsString('addBaseTileLayer',file_get_contents(resource_path($page)));
  // Peringatan konfigurasi Turnstile tidak boleh tampil ke publik.
  $portal=file_get_contents(resource_path('js/Pages/Portal.jsx'));
  $this->assertStringNotContainsString('Mode lokal',$portal);
  $this->assertStringNotContainsString('TURNSTILE_SECRET_KEY',$portal);
 }
 public function test_region_layers_match_nextjs_boundaries_and_stats(): void {
  // Layer wilayah = poligon batas village.json (regionType) + statistik
  // % lunas, persis PBB Next.js; bukan pengelompokan bidang WP.
  $poly=['type'=>'Polygon','coordinates'=>[[[112.2,-7.5],[112.21,-7.5],[112.21,-7.51],[112.2,-7.5]]]];
  Storage::disk('local')->put('pbb-next/maps/village.json',json_encode([
   'type'=>'FeatureCollection','features'=>[
    ['type'=>'Feature','geometry'=>$poly,'properties'=>['name'=>'DESA UJI','regionType'=>'DESA','rt'=>'','rw'=>'','dusun'=>'']],
    ['type'=>'Feature','geometry'=>$poly,'properties'=>['name'=>'DUSUN KRAJAN','regionType'=>'DUSUN','rt'=>'','rw'=>'','dusun'=>'Krajan']],
    ['type'=>'Feature','geometry'=>$poly,'properties'=>['name'=>'RW02','regionType'=>'RW','rt'=>'','rw'=>'02','dusun'=>'']],
    ['type'=>'Feature','geometry'=>$poly,'properties'=>['name'=>'RT01RW02','regionType'=>'RT','rt'=>'01','rw'=>'02','dusun'=>'']],
    ['type'=>'Feature','geometry'=>$poly,'properties'=>['name'=>'BLOK006','regionType'=>'BLOK','rt'=>'','rw'=>'','dusun'=>'','blok'=>'006']],
   ]]));
  TaxData::create(['nop'=>'35.17.040.019.006-0094.0','nama_wp'=>'Siti Aminah','alamat_objek'=>'Jl Uji 2',
   'ketetapan'=>100000,'sisa_tagihan'=>0,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'01','rw'=>'02','payment_status'=>'LUNAS']);
  $r=$this->getJson('/api-peta/wilayah')->assertOk()
   ->assertJsonPath('geojson.features.0.properties.regionType','DESA')
   ->assertJsonPath('geojson.features.3.properties.regionType','RT')
   ->assertJsonPath('geojson.features.4.properties.blok','006')
   ->assertJsonPath('stats.RT_1RW_2.total',2)
   ->assertJsonPath('stats.RT_1RW_2.lunas',1)
   ->assertJsonPath('stats.RW_2.percentage',50)
   ->assertJsonPath('stats.DUSUN_KRAJAN.total',2)
   ->assertJsonPath('stats.BLOK_006.total',2)
   ->assertJsonPath('stats.DESA_TOTAL.percentage',50);
  $this->assertStringNotContainsString('Santoso',$r->getContent());
  $this->assertStringNotContainsString('fullNop',$r->getContent());
  // Saklar GIS publik mati -> endpoint wilayah publik 404, petugas tetap bisa.
  $this->cfg->update(['enable_public_gis'=>false]);
  $this->getJson('/api-peta/wilayah')->assertNotFound();
  $this->actingAs(User::first())->getJson('/api-peta/wilayah-petugas')->assertOk()
   ->assertJsonPath('stats.DESA_TOTAL.total',2);
  // Panel: urutan DS/DN/RW/RT, Blok, WP + warna heatmap Next.js.
  $panel=file_get_contents(resource_path('js/MapLayerControl.jsx'));
  foreach(['DS','DN','Toggle Peta Blok PBB','Toggle Peta Bidang WP','#10b981','#84cc16','#eab308','#f97316','#ef4444','Status Bayar','Sangat Baik'] as $label)
   $this->assertStringContainsString($label,$panel);
  $this->assertLessThan(strpos($panel,"'DN'"),strpos($panel,"'DS'"));
  foreach(['js/Pages/PublicMap.jsx','js/Pages/Gis.jsx'] as $page){
   $src=file_get_contents(resource_path($page));
   $this->assertStringContainsString('NextLayerPanel',$src);
   $this->assertStringContainsString('buildRegionLayers',$src);
  }
  // Publik tidak memuat bidang WP sama sekali (seperti Next.js isPublic).
  $this->assertStringNotContainsString('/api-peta/wp',file_get_contents(resource_path('js/Pages/PublicMap.jsx')));
 }
 public function test_public_map_rate_limited(): void {
  for($i=0;$i<30;$i++) $this->getJson('/api-peta/publik')->assertOk();
  $this->getJson('/api-peta/publik')->assertStatus(429);
 }
 public function test_region_unpaid_detail_public_masked_officer_full(): void {
  // Klik wilayah/blok -> daftar WP belum bayar seperti Next.js.
  TaxData::create(['nop'=>'35.17.040.019.007-0095.0','nama_wp'=>'Siti Aminah','alamat_objek'=>'Jl Uji 2',
   'ketetapan'=>50000,'sisa_tagihan'=>50000,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'01','rw'=>'02','payment_status'=>'BELUM_LUNAS']);
  TaxData::create(['nop'=>'35.17.040.019.006-0096.0','nama_wp'=>'Joko Lunas','alamat_objek'=>'Jl Uji 3',
   'ketetapan'=>60000,'sisa_tagihan'=>0,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'01','rw'=>'02','payment_status'=>'LUNAS']);
  // Publik: tersensor, nominal disembunyikan saklar, hanya belum lunas.
  $r=$this->getJson('/api-peta/belum-bayar?type=RT&rt=1&rw=2&tahun=2026')->assertOk()
   ->assertJsonPath('totalCount',2)->assertJsonPath('totalPiutang',null)
   ->assertJsonPath('data.0.nama_wp','Budi S.')
   ->assertJsonPath('data.0.nop','35.17.040.019.006-XXXX.X')
   ->assertJsonPath('data.0.ketetapan',null)->assertJsonPath('officer',false);
  foreach(['Santoso','Rahasia','0093','Joko'] as $secret)
   $this->assertStringNotContainsString($secret,$r->getContent());
  // Blok dari segmen NOP.
  $this->getJson('/api-peta/belum-bayar?type=BLOK&blok=007&tahun=2026')->assertOk()
   ->assertJsonPath('totalCount',1)->assertJsonPath('data.0.nama_wp','Siti A.');
  // Nominal publik mengikuti saklar.
  $this->cfg->update(['show_nominal_pajak'=>true]);
  $this->getJson('/api-peta/belum-bayar?type=DUSUN&dusun=Krajan&tahun=2026')->assertOk()
   ->assertJsonPath('totalPiutang',150000)->assertJsonPath('data.0.ketetapan',100000);
  // Saklar GIS publik mati -> publik ditolak.
  $this->cfg->update(['enable_public_gis'=>false]);
  $this->getJson('/api-peta/belum-bayar?type=DESA&tahun=2026')->assertForbidden();
  // Petugas: data lengkap.
  $this->actingAs(User::first())->getJson('/api-peta/belum-bayar-petugas?type=RW&rw=2&tahun=2026')
   ->assertOk()->assertJsonPath('officer',true)->assertJsonPath('totalCount',2)
   ->assertJsonPath('data.0.nama_wp','Budi Santoso')
   ->assertJsonPath('data.0.nop','35.17.040.019.006-0093.0')
   ->assertJsonPath('data.0.alamat_objek','Jl Rahasia 1')
   ->assertJsonPath('data.0.ketetapan',100000);
  // PENGGUNA ditolak.
  $pengguna=User::create(['name'=>'Warga','username'=>'warga','password'=>'password12345','role'=>'PENGGUNA','must_change_password'=>false]);
  $this->actingAs($pengguna)->getJson('/api-peta/belum-bayar-petugas?type=DESA&tahun=2026')->assertForbidden();
  // UI: tombol detail di popup + dialog di kedua peta.
  $this->assertStringContainsString('Detail WP Belum Bayar',file_get_contents(resource_path('js/MapLayerControl.jsx')));
  foreach(['js/Pages/PublicMap.jsx'=>'/api-peta/belum-bayar','js/Pages/Gis.jsx'=>'/api-peta/belum-bayar-petugas'] as $page=>$endpoint){
   $src=file_get_contents(resource_path($page));
   $this->assertStringContainsString('RegionUnpaidDialog',$src);
   $this->assertStringContainsString($endpoint,$src);
  }
 }
 public function test_gis_report_derives_blok_from_nop(): void {
  // Regresi error 500 Laporan GIS: tax_data tidak punya kolom blok,
  // kelompok blok diturunkan dari segmen NOP sebelum '-'.
  TaxData::create(['nop'=>'35.17.040.019.007-0095.0','nama_wp'=>'Siti Aminah','alamat_objek'=>'Jl Uji 2',
   'ketetapan'=>50000,'sisa_tagihan'=>0,'tahun'=>2026,'dusun'=>'Krajan','rt'=>'01','rw'=>'02','payment_status'=>'LUNAS']);
  $admin=User::first();
  $this->actingAs($admin)->get('/laporan-gis?tahun=2026')->assertOk()
   ->assertInertia(fn($page)=>$page->component('GisReport')
    ->where('perBlok.0.label','006')->where('perBlok.0.total',1)
    ->where('perBlok.0.belum',1)->where('perBlok.0.terpetakan',1)
    ->where('perBlok.1.label','007')->where('perBlok.1.total',1)
    ->where('perBlok.1.lunas',1)->where('perBlok.1.terpetakan',0));
  $this->actingAs($admin)->get('/laporan-gis/excel?tahun=2026')->assertOk();
  $this->actingAs($admin)->get('/laporan-gis/pdf?tahun=2026')->assertOk();
 }
}
