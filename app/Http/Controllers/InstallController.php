<?php
namespace App\Http\Controllers;
use App\Models\{User,VillageConfig};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
/** Wizard install sederhana: hanya jalan sebelum ada pengguna pertama. */
class InstallController extends Controller {
 public function index() {
  if (User::exists()) return redirect()->route('login');
  return Inertia::render('Install',['checks'=>[
   ['label'=>'PHP 8.4.1+','ok'=>version_compare(PHP_VERSION,'8.4.1','>=')],
   ['label'=>'Ekstensi pdo_sqlite','ok'=>extension_loaded('pdo_sqlite')],
   ['label'=>'Ekstensi zip (impor massal/backup)','ok'=>extension_loaded('zip')],
   ['label'=>'Folder storage bisa ditulis','ok'=>is_writable(storage_path())],
   ['label'=>'Database bisa ditulis','ok'=>is_writable(database_path())],
  ],'tahun'=>(int)date('Y')]);
 }
 public function store(Request $r) {
  abort_if(User::exists(),404);
  $d=$r->validate(['nama_desa'=>'required|string|max:100','kecamatan'=>'nullable|string|max:100',
   'kabupaten'=>'nullable|string|max:100','tahun_pajak'=>'required|integer|min:2000|max:2100',
   'name'=>'required|string|max:100','username'=>'required|string|max:50|alpha_dash',
   'password'=>'required|string|min:12|confirmed']);
  VillageConfig::updateOrCreate(['id'=>1],['nama_desa'=>$d['nama_desa'],
   'kecamatan'=>$d['kecamatan']??'','kabupaten'=>$d['kabupaten']??'','tahun_pajak'=>$d['tahun_pajak']]);
  $admin=User::create(['name'=>$d['name'],'username'=>$d['username'],'password'=>$d['password'],
   'role'=>'ADMIN','must_change_password'=>false]);
  Auth::login($admin); $r->session()->regenerate();
  return redirect()->route('dashboard')->with('success','Install selesai. Selamat datang, '.$admin->name.'.');
 }
}
