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
 public function test_public_and_officer_map_carry_region_layers(): void {
  // Layer desa/dusun/RW/RT/blok untuk toggle+filter; publik tetap tersensor.
  $this->getJson('/api-peta/publik')->assertOk()
   ->assertJsonPath('features.0.properties.desa','Uji')
   ->assertJsonPath('features.0.properties.dusun','Krajan')
   ->assertJsonPath('features.0.properties.rw','02')
   ->assertJsonPath('features.0.properties.rt','01')
   ->assertJsonPath('features.0.properties.blok','006');
  $admin=User::first();
  $this->actingAs($admin)->getJson('/api-peta/wp')->assertOk()
   ->assertJsonPath('features.0.properties.dusun','Krajan')
   ->assertJsonPath('features.0.properties.rw','02')
   ->assertJsonPath('features.0.properties.nama_wp','Budi Santoso');
  $panel=file_get_contents(resource_path('js/MapLayerControl.jsx'));
  foreach(['Desa','Dusun','RW','RT','Blok'] as $label) $this->assertStringContainsString($label,$panel);
  foreach(['js/Pages/PublicMap.jsx','js/Pages/Gis.jsx'] as $page)
   $this->assertStringContainsString('MapLayerPanel',file_get_contents(resource_path($page)));
 }
 public function test_public_map_rate_limited(): void {
  for($i=0;$i<30;$i++) $this->getJson('/api-peta/publik')->assertOk();
  $this->getJson('/api-peta/publik')->assertStatus(429);
 }
}
