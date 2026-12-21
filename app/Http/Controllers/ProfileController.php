<?php
namespace App\Http\Controllers;
use App\Models\{AuditLog,TaxData,User,VillageConfig};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Hash,Storage};
use Inertia\Inertia;
/** Profil sendiri: nama/telepon/password + avatar & tanda tangan privat. */
class ProfileController extends Controller {
 public function index(Request $r) {
  $u=$r->user();
  return Inertia::render('Profile',['profile'=>[
   'id'=>$u->id,'name'=>$u->name,'username'=>$u->username,'role'=>$u->role,
   'phone_number'=>$u->phone_number,'dusun'=>$u->dusun,'rt'=>$u->rt,'rw'=>$u->rw,
   'has_avatar'=>(bool)$u->avatar_path,'has_signature'=>(bool)$u->signature_path]]);
 }
 public function update(Request $r) {
  $d=$r->validate(['name'=>'required|string|max:150','phone_number'=>'nullable|string|max:30']);
  $r->user()->update($d);
  return back()->with('success','Profil diperbarui.');
 }
 public function password(Request $r) {
  $d=$r->validate(['current_password'=>'required','password'=>'required|min:12|confirmed']);
  abort_unless(Hash::check($d['current_password'],$r->user()->password),422,'Password lama salah.');
  $r->user()->update(['password'=>$d['password'],'must_change_password'=>false]);
  AuditLog::record('PROFILE_PASSWORD','User',$r->user()->username,null,$r->user()->id);
  return back()->with('success','Password berhasil diganti.');
 }
 public function avatar(Request $r) { return $this->upload($r,'avatar_path','Avatar'); }
 public function signature(Request $r) { return $this->upload($r,'signature_path','Tanda tangan'); }
 public function destroyAvatar(Request $r) { return $this->remove($r,'avatar_path','Avatar'); }
 public function destroySignature(Request $r) { return $this->remove($r,'signature_path','Tanda tangan'); }
 private function upload(Request $r, string $col, string $label) {
  $max=$col==='avatar_path'?2048:1024; // KB
  $r->validate(['file'=>"required|file|image|mimes:jpg,jpeg,png,webp|max:$max"]);
  $u=$r->user();
  $path=$r->file('file')->store('profil/'.$u->id,'local'); // privat: storage/app/private
  if ($u->$col) Storage::disk('local')->delete($u->$col);
  $u->update([$col=>$path]);
  AuditLog::record('PROFILE_'.strtoupper($col==='avatar_path'?'AVATAR':'SIGNATURE'),'User',$u->username,null,$u->id);
  return back()->with('success',"$label tersimpan.");
 }
 private function remove(Request $r, string $col, string $label) {
  $u=$r->user();
  if ($u->$col) Storage::disk('local')->delete($u->$col);
  $u->update([$col=>null]);
  return back()->with('success',"$label dihapus.");
 }
 /** Avatar hanya untuk pengguna login. */
 public function showAvatar(Request $r, User $user) {
  abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path),404);
  return Storage::disk('local')->response($user->avatar_path,null,['Cache-Control'=>'private, no-store']);
 }
 /** Tanda tangan: pengguna login, atau warga yang PIN-nya terverifikasi untuk
  *  data pajak milik petugas ini (agar tampil di kwitansi publik). */
 public function showSignature(Request $r, User $user) {
  $allowed=(bool)$r->user();
  if (!$allowed && VillageConfig::current()->show_receipt_public) {
   $verified=collect($r->session()->get('pin_verified',[]))->filter()->keys();
   $allowed=$verified->isNotEmpty()
    && TaxData::whereIn('id',$verified)->where('penarik_id',$user->id)->exists();
  }
  abort_unless($allowed,401,'Login atau verifikasi PIN diperlukan.');
  abort_unless($user->signature_path && Storage::disk('local')->exists($user->signature_path),404);
  return Storage::disk('local')->response($user->signature_path,null,['Cache-Control'=>'private, no-store']);
 }
}
