<?php
namespace Database\Seeders;
use App\Models\PaymentLedger;
use App\Models\TaxData;
use App\Models\User;
use App\Models\VillageConfig;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
class DatabaseSeeder extends Seeder {
 public function run(): void {
  VillageConfig::updateOrCreate(['id'=>1],['nama_desa'=>'Balongbesuk','kecamatan'=>'Diwek','kabupaten'=>'Jombang','tahun_pajak'=>2026,'jatuh_tempo'=>'31 Agustus','show_nominal_pajak'=>true,'admin_fee'=>2000]);
  $adminPass=env('ADMIN_PASSWORD');
  if (!$adminPass || strlen($adminPass)<12) throw new \RuntimeException('ADMIN_PASSWORD wajib diisi minimal 12 karakter.');
  $admin=User::firstOrCreate(['username'=>'admin'],['name'=>'Super Admin','password'=>Hash::make($adminPass),'role'=>'ADMIN','must_change_password'=>true]);
  if (!env('SEED_DEMO')) return;
  $petugas=User::updateOrCreate(['username'=>'petugas'],['name'=>'Petugas Penarik','password'=>Hash::make(env('DEMO_PASSWORD') ?: throw new \RuntimeException('DEMO_PASSWORD wajib diisi untuk SEED_DEMO')),'role'=>'PENARIK','dusun'=>'Balongbesuk','rt'=>'001','rw'=>'001','must_change_password'=>false]);
  User::updateOrCreate(['username'=>'pengguna'],['name'=>'Pengguna Lihat Saja','password'=>Hash::make(env('DEMO_PASSWORD') ?: throw new \RuntimeException('DEMO_PASSWORD wajib diisi untuk SEED_DEMO')),'role'=>'PENGGUNA','must_change_password'=>false]);
  $names=['Budi Santoso','Siti Aminah','Agus Wijaya','Dewi Lestari','Joko Prasetyo','Rina Marlina','Slamet Riyadi','Fitri Rahmawati','Hendra Gunawan','Sri Wahyuni',' Bambang Sutrisno','Ani Kusuma','Dedi Supriadi','Maya Putri','Rudi Hartono','Lilis Suryani','Eko Purnomo','Nur Hidayah','Wawan Setiawan','Tuti Alawiyah','Fajar Ramadhan','Intan Permata','Yusuf Maulana','Ratna Sari'];
  $dusun=['Balongbesuk','Krajan','Sumberjo'];
  foreach($names as $i=>$name){
   $ket=45000+($i*7500); $lunas=$i%3!==1; $status=$i===22?'TIDAK_TERBIT':($lunas?'LUNAS':'BELUM_LUNAS');
   $tax=TaxData::updateOrCreate(['nop'=>sprintf('35.17.118.001.001-%04d.0',$i+1),'tahun'=>2026],[
    'nama_wp'=>trim($name),'alamat_objek'=>'Dusun '.$dusun[$i%3].' RT 00'.(($i%4)+1).' RW 001',
    'luas_tanah'=>120+($i*15),'luas_bangunan'=>45+($i*4),'ketetapan'=>$ket,'pokok'=>$ket,'denda'=>0,
    'pembayaran'=>$status==='LUNAS'?$ket:0,'sisa_tagihan'=>$status==='LUNAS'?0:$ket,
    'tanggal_bayar'=>$status==='LUNAS'?now()->subDays($i)->toDateString():null,'tempat_bayar'=>$status==='LUNAS'?'Petugas Desa':null,
    'dusun'=>$dusun[$i%3],'rt'=>'00'.(($i%4)+1),'rw'=>'001','payment_status'=>$status,'penarik_id'=>$petugas->id]);
   if($status==='LUNAS') PaymentLedger::firstOrCreate(['tax_data_id'=>$tax->id,'source'=>'SEED'],[
    'nop'=>$tax->nop,'tahun'=>2026,'nama_wp'=>$tax->nama_wp,'from_status'=>'BELUM_LUNAS','to_status'=>'LUNAS',
    'amount_before'=>0,'amount_after'=>$ket,'sisa_before'=>$ket,'sisa_after'=>0,
    'tanggal_bayar'=>$tax->tanggal_bayar,'tempat_bayar'=>'Petugas Desa','actor_id'=>$petugas->id]);
  }
 }
}
