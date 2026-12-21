<?php
namespace App\Http\Controllers;
use App\Models\VillageConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
class SettingsController extends Controller {
 public function index() {
  $cfg=VillageConfig::current();
  // logo_url hanya bila berkasnya ada di disk public (/storage/...).
  $logoUrl=($cfg->logo_path && Storage::disk('public')->exists($cfg->logo_path))
   ? Storage::disk('public')->url($cfg->logo_path) : null;
  return Inertia::render('Settings',['config'=>[...$cfg->toArray(),'logo_url'=>$logoUrl]]);
 }
 public function update(Request $request) {
  $d=$request->validate(['nama_desa'=>'required|string|max:100','kecamatan'=>'nullable|string|max:100','kabupaten'=>'nullable|string|max:100',
   'alamat_kantor'=>'nullable|string|max:255','nama_kades'=>'nullable|string|max:150',
   'email'=>'nullable|email|max:255','kode_pos'=>'nullable|string|max:10','tahun_pajak'=>'required|integer|min:2000|max:2100',
   'jatuh_tempo'=>'required|string|max:50','show_nominal_pajak'=>'boolean','show_receipt_public'=>'boolean','admin_fee'=>'integer|min:0',
   'bapenda_url'=>['nullable','url','max:255',fn($a,$v,$fail)=>\App\Services\PublicHttpsUrl::ok($v)?:$fail('URL Bapenda wajib HTTPS publik.')],'enable_bapenda_sync'=>'boolean','enable_public_gis'=>'boolean',
   'logo'=>'nullable|file|image|mimes:jpg,jpeg,png,webp|max:2048','remove_logo'=>'boolean',
   'map_center_lat'=>'nullable|required_with:map_center_lng|numeric|between:-90,90',
   'map_center_lng'=>'nullable|required_with:map_center_lat|numeric|between:-180,180',
   'enable_archive'=>'boolean','enable_push'=>'boolean','enable_pbb_mobile'=>'boolean',
   'epay_url'=>['nullable','url','max:255',fn($a,$v,$fail)=>\App\Services\PublicHttpsUrl::ok($v)?:$fail('URL EPAY wajib HTTPS publik.')]]);
  $cfg=VillageConfig::current();
  // Logo desa publik (tampil di portal): disk public, berkas lama dibuang.
  if ($request->hasFile('logo')) {
   $path=$request->file('logo')->store('logo-desa','public');
   if ($cfg->logo_path) Storage::disk('public')->delete($cfg->logo_path);
   $d['logo_path']=$path;
  } elseif (!empty($d['remove_logo'])) {
   if ($cfg->logo_path) Storage::disk('public')->delete($cfg->logo_path);
   $d['logo_path']=null;
  }
  unset($d['logo'],$d['remove_logo']);
  $cfg->update($d); return back()->with('success','Pengaturan desa disimpan.');
 }
}
