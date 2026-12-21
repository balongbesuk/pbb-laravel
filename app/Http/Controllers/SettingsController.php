<?php
namespace App\Http\Controllers;
use App\Models\VillageConfig;
use Illuminate\Http\Request;
use Inertia\Inertia;
class SettingsController extends Controller {
 public function index() { return Inertia::render('Settings',['config'=>VillageConfig::current()]); }
 public function update(Request $request) {
  $d=$request->validate(['nama_desa'=>'required|string|max:100','kecamatan'=>'nullable|string|max:100','kabupaten'=>'nullable|string|max:100',
   'alamat_kantor'=>'nullable|string|max:255','nama_kades'=>'nullable|string|max:150','tahun_pajak'=>'required|integer|min:2000|max:2100',
   'jatuh_tempo'=>'required|string|max:50','show_nominal_pajak'=>'boolean','show_receipt_public'=>'boolean','admin_fee'=>'integer|min:0',
   'bapenda_url'=>['nullable','url','max:255',fn($a,$v,$fail)=>\App\Services\PublicHttpsUrl::ok($v)?:$fail('URL Bapenda wajib HTTPS publik.')],'enable_bapenda_sync'=>'boolean','enable_public_gis'=>'boolean']);
  VillageConfig::current()->update($d); return back()->with('success','Pengaturan desa disimpan.');
 }
}
